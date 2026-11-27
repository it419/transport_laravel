<?php

namespace App\Livewire\Telecalling;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Telecalling\CallQuery;
use App\Rules\StorableText;
use App\Services\Telecalling\CallAccess;
use App\Services\Telecalling\CallMessages;
use App\Services\Telecalling\Calls;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Log / edit a call (CI3 Telecalling::add_telecalling + save_telecalling + update_telecalling; decisions TC4, TC5). */
#[Layout('layouts.app')]
class CallForm extends Component
{
    use ReauthorizesOnUpdate;

    public const SAVE_LIMIT = 30;

    #[Locked]
    public ?int $callId = null;

    /** The edited call's academy: still accepted if it was closed since. */
    #[Locked]
    public ?int $currentAcademy = null;

    /** The edited call's role and assignee: kept valid if the assignee left or changed role since (review I1). */
    #[Locked]
    public ?int $currentRole = null;

    #[Locked]
    public ?int $currentStaff = null;

    public string $callerName = '';

    public string $callerNo = '';

    public string $callNature = '';

    public string $callMode = '';

    public string $callFrom = '';

    public ?int $roleId = null;

    public ?int $staffId = null;

    public ?int $academyId = null;

    public string $description = '';

    public string $remarks = '';

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', $this->callId === null ? 'add_telecalling' : 'update_telecalling');
    }

    public function mount(CallQuery $query, CallAccess $access, ?int $call = null): void
    {
        $this->callId = $call;
        $this->authorizeAccess();
        if ($call === null) {
            return;
        }

        $row = $query->find($call, $access->academies(auth()->user()), 0) ?? abort(404);
        $this->callerName = trim((string) $row->caller_name);
        $this->callerNo = trim((string) $row->caller_no);
        $this->callNature = (string) $row->call_nature;
        $this->callMode = (string) $row->call_mode;
        $this->callFrom = (string) $row->call_from;
        $this->roleId = (int) $row->id ?: null;
        $this->staffId = (int) $row->staff_id ?: null;
        $this->currentRole = $this->roleId;
        $this->currentStaff = $this->staffId;
        $this->academyId = (int) $row->academy_id ?: null;
        $this->currentAcademy = $this->academyId;
        $this->description = trim((string) $row->description);
        $this->remarks = trim((string) $row->remarks);
    }

    public function updatedRoleId(): void
    {
        $this->staffId = null; // the assignee belongs to the role
    }

    protected function rules(): array
    {
        $query = app(CallQuery::class);
        $academies = array_keys($query->academyOptions(app(CallAccess::class)->academies(auth()->user())));
        if ($this->currentAcademy !== null) {
            $academies[] = $this->currentAcademy;
        }

        return [
            'callerName' => ['required', 'string', 'max:121', new StorableText],
            'callerNo' => ['required', 'regex:/^\d{10}$/'],
            'callNature' => ['required', Rule::in(array_keys(CallQuery::NATURE))],
            'callMode' => ['required', Rule::in(array_keys(CallQuery::MODE))],
            'callFrom' => ['required', Rule::in(array_keys(CallQuery::FROM))],
            'roleId' => ['required', 'integer', Rule::in(array_filter([...array_keys($query->roleOptions()), $this->currentRole]))],
            'staffId' => ['required', 'integer', Rule::in($this->staffChoices($query)), function ($attribute, $value, $fail) {
                // The assignee may resolve their own calls (TC2): taking a call yourself would skip verify_telecalling
                // (hardening H9). A call already assigned to you by someone else stays as it is.
                if ((int) $value === (int) auth()->id() && (int) $value !== (int) $this->currentStaff && ! Gate::allows('menu', 'verify_telecalling')) {
                    $fail('Assign the call to someone else; only staff who may resolve calls can take one themselves.');
                }
            }],
            'academyId' => ['required', 'integer', Rule::in($academies)],
            'description' => ['required', 'string', 'max:250', new StorableText],
            'remarks' => ['nullable', 'string', 'max:222', new StorableText],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['callerName' => 'caller name', 'callerNo' => 'caller mobile', 'callNature' => 'nature of call', 'callMode' => 'mode', 'callFrom' => 'call from',
            'roleId' => 'role', 'staffId' => 'assignee', 'academyId' => 'academy'];
    }

    protected function messages(): array
    {
        return [
            'callerNo.regex' => 'Enter the caller\'s 10-digit mobile, digits only (the WhatsApp goes there).',
            'staffId.in' => 'Choose an active staff member of the chosen role.',
            'academyId.in' => 'Choose one of your academies.',
        ];
    }

    public function save(Calls $calls, CallMessages $messages)
    {
        Gate::authorize('menu', $this->callId === null ? 'add_telecalling' : 'update_telecalling');
        $this->validate();
        $fields = [
            'caller_name' => $this->callerName, 'caller_no' => $this->callerNo, 'call_nature' => $this->callNature, 'call_mode' => $this->callMode,
            'call_from' => $this->callFrom, 'role_id' => $this->roleId, 'staff_id' => $this->staffId, 'academy_id' => $this->academyId,
            'description' => $this->description, 'remarks' => $this->remarks,
        ];

        if ($this->callId !== null) {
            app(CallQuery::class)->find($this->callId, app(CallAccess::class)->academies(auth()->user()), 0) ?? abort(404);
            try {
                $calls->update($this->callId, $fields);
            } catch (RecordNotFoundException) {
                abort(404);
            }

            return redirect()->route('telecalling.show', $this->callId)->with('toast', ['message' => 'Call updated.', 'tone' => 'success']);
        }

        // Each new call sends WhatsApp: at most 30 per person in 10 minutes (review M2).
        // Counted before the work (hit, then compare): parallel saves cannot all pass the check first (hardening H10).
        if (RateLimiter::hit('telecalling-save:'.auth()->id(), 600) > self::SAVE_LIMIT) {
            $this->addError('callerName', 'Too many calls logged in a short time; wait a few minutes and save again.');

            return null;
        }
        // Save pressed twice: the call (and its messages) once per form.
        if (! Cache::add('call-form-saved:'.$this->getId(), true, 300)) {
            return redirect()->route('telecalling.index');
        }
        try {
            $id = $calls->create($fields, (int) auth()->id());
        } catch (\Throwable $e) {
            Cache::forget('call-form-saved:'.$this->getId());

            throw $e;
        }

        $sent = $messages->logged($id);
        $ticket = DB::table('telecalling')->where('call_id', $id)->value('ticket_no');
        $names = ['caller' => 'the caller', 'assignee' => 'the assignee', 'supervisor' => 'the supervisor'];
        $failed = array_keys(array_filter($sent, fn (bool $ok) => ! $ok));
        $message = "Call logged, ticket {$ticket}. ".($failed === []
            ? 'WhatsApp sent to '.self::join(array_map(fn ($r) => $names[$r], array_keys($sent))).'.'
            : 'WhatsApp not sent to '.self::join(array_map(fn ($r) => $names[$r], $failed)).'; see the call for details.');

        return redirect()->route('telecalling.show', $id)->with('toast', ['message' => $message, 'tone' => $failed === [] ? 'success' : 'warning']);
    }

    /** Active staff of the chosen role, plus the call's own assignee while the call keeps its role (review I1). */
    private function staffChoices(CallQuery $query): array
    {
        $ids = array_keys($query->staffOptions($this->roleId));
        if ($this->currentStaff !== null && $this->roleId === $this->currentRole) {
            $ids[] = $this->currentStaff;
        }

        return $ids;
    }

    private static function join(array $items): string
    {
        return count($items) > 1 ? implode(', ', array_slice($items, 0, -1)).' and '.end($items) : (string) ($items[0] ?? 'nobody');
    }

    public function render(CallQuery $query, CallAccess $access)
    {
        $academies = $query->academyOptions($access->academies(auth()->user()));
        if ($this->currentAcademy !== null && ! isset($academies[$this->currentAcademy])) {
            $academies[$this->currentAcademy] = trim((string) DB::table('academy')->where('academy_id', $this->currentAcademy)->value('academy')).' (closed)';
        }
        $staff = $query->staffOptions($this->roleId);
        $roles = $query->roleOptions();
        if ($this->currentRole !== null && ! isset($roles[$this->currentRole])) {
            $roles[$this->currentRole] = trim((string) DB::table('roles')->where('id', $this->currentRole)->value('role_name')).' (inactive)';
        }
        if ($this->currentStaff !== null && $this->roleId === $this->currentRole && ! isset($staff[$this->currentStaff])) {
            $s = DB::table('staff')->where('staff_id', $this->currentStaff)->first(['first_name', 'last_name', 'username', 'role_id', 'status']);
            $staff[$this->currentStaff] = $s === null ? 'Staff '.$this->currentStaff.' (removed)'
                : trim(trim($s->first_name.' '.$s->last_name).' ('.$s->username.')').((int) $s->status !== 1 ? ' (inactive)' : ' (now another role)');
        }

        return view('livewire.telecalling.call-form', [
            'roles' => $roles,
            'staff' => $staff,
            'academies' => $academies,
            'assigneeOpen' => $this->staffId !== null && isset($staff[$this->staffId]) ? $query->assignedOpenCount($this->staffId) : null,
            'supervisor' => trim((string) config('services.telecalling.supervisor_mobile')) !== '',
        ])->title($this->callId ? 'Edit call' : 'Log a call');
    }
}
