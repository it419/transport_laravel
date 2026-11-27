<?php

namespace App\Livewire\Software;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Services\Software\ShiftTimingStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Shift times of a role at every academy (CI3 Software::add_shift_timing), with "fill" for many academies at once. */
#[Layout('layouts.app')]
#[Title('Shift timings')]
class ShiftTimings extends Component
{
    use ReauthorizesOnUpdate;

    private const TIME = 'regex:/^([01]\d|2[0-3]):[0-5]\d$/';

    #[Url]
    public ?int $role = null;

    public string $search = '';

    /** @var array<int, array{in: string, out: string}> academy_id => times on the form */
    public array $times = [];

    /**
     * What the form loaded: only rows the user changed against it are saved, so a change someone else saved after this
     * form opened is not written back (review).
     *
     * @var array<int, array{in: string, out: string}>
     */
    #[Locked]
    public array $loaded = [];

    public string $fillIn = '';

    public string $fillOut = '';

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', 'add_shift_timing');
    }

    public function mount(ShiftTimingStore $store): void
    {
        $this->authorizeAccess();
        $this->load($store);
    }

    public function updatedRole(ShiftTimingStore $store): void
    {
        $this->resetErrorBag();
        $this->load($store);
    }

    public function fillAll(ShiftTimingStore $store): void
    {
        $this->applyFill($store, onlyEmpty: false);
    }

    public function fillEmpty(ShiftTimingStore $store): void
    {
        $this->applyFill($store, onlyEmpty: true);
    }

    public function save(ShiftTimingStore $store): void
    {
        Gate::authorize('menu', 'add_shift_timing');
        $this->activeRole() ?? abort(404);
        $this->validate(['times.*.in' => ['nullable', self::TIME], 'times.*.out' => ['nullable', self::TIME]], [
            'times.*.in.regex' => 'Use a time such as 08:30.', 'times.*.out.regex' => 'Use a time such as 16:00.',
        ]);

        $known = array_flip(array_column($store->academies(), 'id'));
        $changed = [];
        foreach (array_intersect_key($this->times, $known) as $academyId => $time) {
            $now = ['in' => trim((string) ($time['in'] ?? '')), 'out' => trim((string) ($time['out'] ?? ''))];
            if ($now !== ($this->loaded[$academyId] ?? ['in' => '', 'out' => ''])) {
                $changed[$academyId] = $now;
            }
        }
        $written = $store->save($this->role, $changed);
        $this->load($store);
        $this->dispatch('toast', message: $written === 0 ? 'Nothing changed.' : "Shift timings saved for {$written} ".($written === 1 ? 'academy.' : 'academies.'), tone: $written === 0 ? 'info' : 'success');
    }

    public function render(ShiftTimingStore $store)
    {
        return view('livewire.software.shift-timings', [
            'roles' => DB::table('roles')->where('status', '1')->orderBy('role_name')->pluck('role_name', 'id')->all(),
            'academies' => $this->role ? $this->shown($store) : [],
            'roleName' => $this->activeRole(),
        ]);
    }

    /** @return list<array{id: int, name: string, active: bool}> the academies matching the search */
    private function shown(ShiftTimingStore $store): array
    {
        $q = mb_strtolower(trim($this->search));

        return array_values(array_filter($store->academies(), fn (array $a) => $q === '' || str_contains(mb_strtolower($a['name']), $q)));
    }

    private function applyFill(ShiftTimingStore $store, bool $onlyEmpty): void
    {
        Gate::authorize('menu', 'add_shift_timing');
        $this->activeRole() ?? abort(404);
        $this->validate(['fillIn' => ['required', self::TIME], 'fillOut' => ['required', self::TIME]], [
            'fillIn.regex' => 'Use a time such as 08:30.', 'fillOut.regex' => 'Use a time such as 16:00.',
        ], ['fillIn' => 'in time', 'fillOut' => 'out time']);

        foreach ($this->shown($store) as $academy) {
            $now = $this->times[$academy['id']] ?? ['in' => '', 'out' => ''];
            if (! $onlyEmpty || ($now['in'] === '' && $now['out'] === '')) {
                $this->times[$academy['id']] = ['in' => $this->fillIn, 'out' => $this->fillOut];
            }
        }
    }

    private function activeRole(): ?string
    {
        return $this->role ? DB::table('roles')->where('id', $this->role)->where('status', '1')->value('role_name') : null;
    }

    private function load(ShiftTimingStore $store): void
    {
        $this->times = $this->loaded = [];
        if ($this->role === null) {
            return;
        }
        $this->activeRole() ?? abort(404);
        $saved = $store->times($this->role);
        foreach ($store->academies() as $academy) {
            $this->times[$academy['id']] = $saved[$academy['id']] ?? ['in' => '', 'out' => ''];
        }
        $this->loaded = $this->times;
    }
}
