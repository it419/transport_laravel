<?php

namespace App\Livewire\Documents;

use App\Auth\StaffAcademies;
use App\Queries\Documents\DocumentQuery;
use App\Services\Documents\DocumentRegister;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Where each vehicle's RC, permit and fitness papers are, a category at a time (CI3 Document::add_document +
 * save_document). Only vehicles of the user's academies are listed and saved (admins: all; H7).
 */
#[Layout('layouts.app')]
#[Title('Vehicle documents')]
class DocumentPage extends Component
{
    /** CI3's menu group "Document Management". */
    public const GROUP = 47;

    #[Url(as: 'category')]
    public ?int $categoryId = null;

    /** @var array<int, array<string, string>> vehicle_id => paper => status */
    public array $papers = [];

    /** @var array<string, string> the "apply to all" row (DM7) */
    public array $fill = [];

    /** True after "apply to all" until Save; the page asks before leaving or switching category. */
    public bool $unsaved = false;

    /** @var array<int, array<string, string>> the statuses as loaded: Save writes only what differs from them */
    #[Locked]
    public array $loaded = [];

    public function mount(DocumentQuery $query): void
    {
        Gate::authorize('menu', ['add_document', self::GROUP]);
        if ($this->categoryId !== null && ! isset($query->categories()[$this->categoryId])) {
            $this->categoryId = null;
        }
        $this->load($query);
    }

    public function updatedCategoryId(DocumentQuery $query): void
    {
        if ($this->categoryId !== null && ! isset($query->categories()[$this->categoryId])) {
            $this->categoryId = null;
        }
        $this->resetValidation();
        $this->fill = [];
        $this->load($query);
        $this->dispatch('documents-clean');
    }

    /** Sets one paper's status for every vehicle listed; nothing is saved until Save (DM7). */
    public function applyToAll(string $paper): void
    {
        Gate::authorize('menu', ['add_document', self::GROUP]);
        abort_unless(isset(DocumentQuery::PAPERS[$paper]), 404);
        $value = (string) ($this->fill[$paper] ?? '');
        abort_unless($value === '' || isset(DocumentQuery::STATUSES[$value]), 422);
        foreach (array_keys($this->papers) as $vehicleId) {
            $this->papers[$vehicleId][$paper] = $value;
        }
        $this->unsaved = true;
    }

    public function save(DocumentRegister $register, DocumentQuery $query): void
    {
        Gate::authorize('menu', ['add_document', self::GROUP]);
        abort_if($this->categoryId === null, 404);

        $written = $register->save($this->categoryId, $this->papers, $this->loaded, (int) auth()->id(), StaffAcademies::of(auth()->user()));
        $this->load($query);
        $this->dispatch('documents-clean');
        $this->dispatch('toast', message: $written === 0 ? 'Nothing changed.' : "Documents saved for {$written} ".($written === 1 ? 'vehicle' : 'vehicles').'.', tone: $written === 0 ? 'info' : 'success');
    }

    public function render(DocumentQuery $query)
    {
        $vehicles = $this->categoryId === null ? [] : $query->vehiclesForCategory($this->categoryId, StaffAcademies::of(auth()->user()));
        $today = Carbon::today();

        $figures = [];
        $expired = 0;
        foreach ($vehicles as $v) {
            foreach (array_keys(DocumentQuery::PAPERS) as $paper) {
                $label = DocumentQuery::statusLabel($v->{$paper});
                $figures[$paper][$label] = ($figures[$paper][$label] ?? 0) + 1;
            }
            $expired += count($v->expiry);
        }

        // Figures in the order of the status list, then anything else (old values), then "Not set".
        $order = array_flip([...array_values(DocumentQuery::STATUSES), 'Not set']);
        foreach ($figures as $paper => $counts) {
            uksort($counts, fn ($a, $b) => ($order[$a] ?? 50) <=> ($order[$b] ?? 50) ?: strcmp($a, $b));
            $figures[$paper] = $counts;
        }

        return view('livewire.documents.document-page', [
            'categories' => $query->categories(),
            'vehicles' => $vehicles,
            'figures' => $figures,
            'expired' => $expired,
            'twoRows' => count(array_filter($vehicles, fn ($v) => $v->rows > 1)),
            'statuses' => DocumentQuery::STATUSES,
            'today' => $today,
            'canExport' => Gate::allows('menu', ['csv_download', self::GROUP]),
            'canIssued' => Gate::allows('menu', ['document_log', self::GROUP]),
        ]);
    }

    private function load(DocumentQuery $query): void
    {
        $this->papers = $this->loaded = [];
        $this->unsaved = false;
        if ($this->categoryId === null) {
            return;
        }
        foreach ($query->vehiclesForCategory($this->categoryId, StaffAcademies::of(auth()->user())) as $v) {
            foreach (array_keys(DocumentQuery::PAPERS) as $paper) {
                $this->papers[$v->vehicle_id][$paper] = $this->loaded[$v->vehicle_id][$paper] = $v->{$paper};
            }
        }
    }
}
