<?php

namespace App\Livewire\Documents;

use App\Auth\StaffAcademies;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Documents\DocumentQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Documents\DocumentRegister;
use App\Support\LegacyUploads;
use App\Support\Name;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Papers handed out (CI3 Document::document_log + add_issued/save_issued), with the issue form, "mark returned" and
 * the history of every issue (decision DM4). Each open issue is its own entry; papers out with no issue on record
 * (old system, or set on the documents page) are one entry per vehicle.
 *
 * Everything is limited to vehicles of the user's academies (admins: all; H7): the lists, the history, the vehicles
 * offered, issuing (another academy's vehicle is a validation error) and returning (re-checked when saved).
 */
#[Layout('layouts.app')]
#[Title('Papers issued out')]
class IssuedPage extends Component
{
    use ReauthorizesOnUpdate;

    use WithFileUploads;

    #[Url(as: 'category')]
    public ?int $categoryId = null;

    #[Url(as: 'q')]
    public string $search = '';

    // The issue form
    public ?int $vehicleId = null;

    /** @var list<string> */
    public array $issuePapers = [];

    public string $issuedTo = '';

    public string $mobile = '';

    public string $issuedOn = '';

    public string $purpose = '';

    public $file = null;

    /** The entry the "mark returned" dialog is about: "i<issue id>" or "v<vehicle id>"; set only by confirmReturn(). */
    #[Locked]
    public ?string $returnKey = null;

    public string $returnedOn = '';

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', ['document_log', DocumentPage::GROUP]);
    }

    public function mount(): void
    {
        $this->authorizeAccess();
        $this->issuedOn = $this->returnedOn = Carbon::today()->toDateString();
        $v = request()->integer('vehicle');
        $this->vehicleId = $v > 0 && app(DocumentQuery::class)->vehicleIn($v, $this->academies()) ? $v : null;
    }

    public function issue(DocumentRegister $register): void
    {
        Gate::authorize('menu', ['document_log', DocumentPage::GROUP]);
        $this->mobile = preg_replace('/\D/', '', $this->mobile) ?? '';
        $academies = $this->academies();
        $this->validate([
            'vehicleId' => ['required', 'integer', Rule::exists('vehicle', 'vehicle_id')->where('status', 1)
                ->when($academies !== null, fn ($rule) => $rule->whereIn('academy_id', $academies))],
            'issuePapers' => ['required', 'array', 'min:1'],
            'issuePapers.*' => [Rule::in(array_keys(DocumentQuery::PAPERS))],
            'issuedTo' => ['required', 'string', 'max:111', new StorableText],
            'mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'issuedOn' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:2000-01-01'],
            'purpose' => ['nullable', 'string', 'max:255', new StorableText],
            'file' => ['nullable', 'file', 'max:'.LegacyUploads::MAX_KB, 'extensions:pdf,jpg,jpeg,png', new AllowedDocument],
        ], ['mobile.regex' => 'Enter a 10-digit mobile number.', 'issuePapers.required' => 'Choose at least one paper.'], [
            'vehicleId' => 'vehicle', 'issuedTo' => 'name', 'issuedOn' => 'issue date',
        ]);

        $register->issue((int) $this->vehicleId, $this->issuePapers, $this->issuedTo, $this->mobile ?: null, $this->issuedOn, $this->purpose ?: null, $this->file, (int) auth()->id());

        $this->reset('vehicleId', 'issuePapers', 'issuedTo', 'mobile', 'purpose', 'file');
        $this->issuedOn = Carbon::today()->toDateString();
        $this->dispatch('toast', message: 'Papers issued.', tone: 'success');
    }

    public function confirmReturn(DocumentQuery $query, string $key): void
    {
        Gate::authorize('menu', ['document_log', DocumentPage::GROUP]);
        if (! collect($query->issuedOut(academies: $this->academies()))->firstWhere('key', $key)) {
            $this->dispatch('toast', message: 'These papers are already back.', tone: 'info');

            return;
        }
        $this->returnKey = $key;
        $this->returnedOn = Carbon::today()->toDateString();
        $this->resetValidation('returnedOn');
        $this->dispatch('open-modal', 'mark-returned');
    }

    public function markReturned(DocumentRegister $register, DocumentQuery $query): void
    {
        Gate::authorize('menu', ['document_log', DocumentPage::GROUP]);
        $this->validate(['returnedOn' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']], [], ['returnedOn' => 'return date']);
        $key = $this->returnKey ?? '';
        // The vehicle's academy is checked again: it may have been taken from the user since the dialog opened (H7).
        $vehicleId = match (true) {
            preg_match('/^i(\d+)$/', $key, $m) === 1 => $query->issue((int) $m[1])?->vehicle_id,
            preg_match('/^v(\d+)$/', $key, $m) === 1 => (int) $m[1],
            default => null,
        };
        abort_if($vehicleId !== null && ! $query->vehicleIn($vehicleId, $this->academies()), 404);
        try {
            if (preg_match('/^i(\d+)$/', $key, $m) === 1) {
                $register->markReturned((int) $m[1], $this->returnedOn, (int) auth()->id());
            } elseif (preg_match('/^v(\d+)$/', $key, $m) === 1) {
                $register->returnUntracked((int) $m[1], $this->returnedOn, (int) auth()->id());
            } else {
                return;
            }
        } catch (RecordNotFoundException) {
            $this->returnKey = null;
            $this->dispatch('close-modal', 'mark-returned');
            $this->dispatch('toast', message: 'These papers are already back.', tone: 'info');

            return;
        }
        $this->returnKey = null;
        $this->dispatch('close-modal', 'mark-returned');
        $this->dispatch('toast', message: 'Marked returned: the papers are at the office again.', tone: 'success');
    }

    public function render(DocumentQuery $query)
    {
        $academies = $this->academies();
        $out = $query->issuedOut($this->categoryId, $this->search, $academies);
        $history = $query->history(limit: 30, academies: $academies);
        $vehicles = $query->vehicleChoices($academies);
        $selected = $this->vehicleId !== null && isset($vehicles[$this->vehicleId]) ? $this->vehicleId : null;
        $vehicleIds = array_unique([...array_column($history, 'vehicle_id'), ...($selected ? [$selected] : [])]);
        $rc = $vehicleIds === [] ? [] : DB::table('vehicle')->whereIn('vehicle_id', $vehicleIds)->pluck('rc_number', 'vehicle_id')->all();
        $staff = DB::table('staff')->whereIn('staff_id', array_unique(array_filter([...array_column($history, 'issued_by'), ...array_column($history, 'returned_by')])) ?: [0])
            ->get(['staff_id', 'first_name', 'last_name'])->mapWithKeys(fn ($s) => [$s->staff_id => Name::display(trim($s->first_name.' '.$s->last_name))])->all();
        $today = Carbon::today();
        $since = fn (object $entry) => $entry->issue ? $entry->issue->issued_on : ($entry->row->issued_date ?? null);

        return view('livewire.documents.issued-page', [
            'out' => $out,
            'history' => $history,
            'rc' => $rc,
            'staff' => $staff,
            'categories' => $query->categories(),
            'vehicles' => $vehicles,
            'papers' => DocumentQuery::PAPERS,
            'selectedOut' => $selected ? ($query->papersOut([$selected])[$selected] ?? []) : [],
            'since' => $since,
            'days' => fn (?string $date) => $date && ($d = DocumentQuery::date(substr($date, 0, 10))) ? (int) $d->diffInDays($today) : null,
            'longOut' => count(array_filter($out, fn ($e) => ($s = $since($e)) && ($d = DocumentQuery::date(substr((string) $s, 0, 10))) && $d->diffInDays($today) > 30)),
            'vehiclesOut' => count(array_unique(array_column($out, 'vehicle_id'))),
            'returnedThisMonth' => DB::table('lv_document_issues')->where('returned_on', '>=', $today->copy()->startOfMonth()->toDateString())
                ->when($academies !== null, fn ($q) => $q->whereIn('vehicle_id', DB::table('vehicle')->select('vehicle_id')->whereIn('academy_id', $academies)))->count(),
            'returning' => $this->returnKey !== null ? collect($query->issuedOut(academies: $academies))->firstWhere('key', $this->returnKey) : null,
        ]);
    }

    /** @return list<int>|null the user's academies; null for admins (H7) */
    private function academies(): ?array
    {
        return StaffAcademies::of(auth()->user());
    }
}
