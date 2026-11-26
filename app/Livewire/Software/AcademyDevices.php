<?php

namespace App\Livewire\Software;

use App\Services\Software\AcademyDevices as Devices;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Which biometric devices each academy's attendance comes from (live CI3 Software::academy_devices / save_academy_devices). */
#[Layout('layouts.app')]
#[Title('Academy devices')]
class AcademyDevices extends Component
{
    /** '' all, 'code' set here, 'name' by device name only, 'none' no device, 'multi' more than one device */
    #[Url]
    public string $show = '';

    #[Url(as: 'q')]
    public string $search = '';

    /** The academy whose devices the dialog edits; set only by edit() after its checks. */
    #[Locked]
    public ?int $editing = null;

    /** @var list<int|string> */
    public array $selected = [];

    public function mount(): void
    {
        Gate::authorize('menu', 'academy_devices');
    }

    public function edit(Devices $devices, int $academyId): void
    {
        Gate::authorize('menu', 'update_academy_devices');
        $academy = $this->academy($devices, $academyId) ?? abort(404);
        $this->editing = $academyId;
        $this->selected = $academy['ids'];
        $this->resetErrorBag();
        $this->dispatch('open-modal', 'academy-devices');
    }

    public function save(Devices $devices): void
    {
        Gate::authorize('menu', 'update_academy_devices');
        $academy = $this->academy($devices, $this->editing ?? abort(404)) ?? abort(404);
        $this->validate(['selected' => ['array'], 'selected.*' => ['integer']]);

        try {
            $devices->save($academy['id'], $this->selected);
        } catch (InvalidArgumentException $e) {
            $this->addError('selected', $e->getMessage());

            return;
        }

        $this->editing = null;
        $this->selected = [];
        $this->dispatch('close-modal', 'academy-devices');
        $this->dispatch('toast', message: 'Devices saved for '.$academy['name'].'.', tone: 'success');
    }

    public function render(Devices $devices)
    {
        $all = $devices->academies();
        $q = mb_strtolower(trim($this->search));
        $rows = array_values(array_filter($all, fn (array $a) => match ($this->show) {
            'code', 'name', 'none' => $a['source'] === $this->show,
            'multi' => count($a['ids']) > 1,
            default => true,
        } && ($q === '' || str_contains(mb_strtolower($a['name']), $q))));

        $usedBy = $devices->usedBy($all);
        $editing = $this->editing !== null ? collect($all)->firstWhere('id', $this->editing) : null;
        $shared = [];
        foreach ($this->selected as $id) {
            $others = array_diff_key($usedBy[(int) $id] ?? [], [(int) $this->editing => true]);
            if ($others !== []) {
                $shared[$devices->label((int) $id)] = array_values($others);
            }
        }

        // Devices of the academy being edited that the biometric database no longer has: shown so they can be unticked.
        $unknown = $editing === null ? [] : array_values(array_diff(
            array_unique(array_map('intval', [...$editing['ids'], ...$this->selected])),
            array_keys($devices->devices()),
        ));

        return view('livewire.software.academy-devices', [
            'unknownDevices' => $unknown,
            'hasCodeColumn' => $devices->hasCodeColumn(),
            'rows' => $rows,
            'total' => count($all),
            'counts' => $devices->counts($all),
            'deviceList' => $devices->devices(),
            'unreadable' => $devices->unreadable(),
            'canEdit' => Gate::allows('menu', 'update_academy_devices'),
            'editingAcademy' => $editing,
            'shared' => $shared,
            'devices' => $devices,
        ]);
    }

    /** @return array{id: int, name: string, ids: list<int>}|null an active academy */
    private function academy(Devices $devices, int $id): ?array
    {
        return collect($devices->academies())->firstWhere('id', $id);
    }
}
