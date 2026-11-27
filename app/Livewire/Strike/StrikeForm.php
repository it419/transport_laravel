<?php

namespace App\Livewire\Strike;

use App\Auth\StaffAcademies;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Strike\StrikeSettlementQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Strike\StrikeSettlements;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Record / edit a strike (CI3 Strikesettlement::add_strike_settlement + save + update). Only within the staff member's
 * academies (H7; admins: all): the form offers those academies and their zones, refuses any other on save, and edits
 * only a strike of theirs, checked again on save. The side panel counts only their academies' strikes.
 */
#[Layout('layouts.app')]
class StrikeForm extends Component
{
    use ReauthorizesOnUpdate;

    use WithFileUploads;

    #[Locked]
    public ?int $settlementId = null;

    /** The zone and academy the edited strike has now: kept valid even if they were deactivated since. */
    #[Locked]
    public array $current = ['zone' => null, 'academy' => null];

    #[Locked]
    public ?string $currentDocument = null;

    public ?int $zoneId = null;

    public ?int $academyId = null;

    public string $incidentDate = '';

    public string $description = '';

    /** @var TemporaryUploadedFile|null */
    public $document = null;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', 'add_strike_settlement');
    }

    public function mount(?int $settlement = null)
    {
        $this->authorizeAccess();
        $this->incidentDate = now()->toDateString(); // CI3 default

        if ($settlement === null) {
            return null;
        }

        $row = app(StrikeSettlementQuery::class)->find($settlement, StaffAcademies::of(auth()->user())) ?? abort(404);
        if ((int) $row->resolved_status === 1) {
            return redirect()->route('strike.index')->with('toast', ['message' => 'Resolved records cannot be edited', 'tone' => 'info']);
        }

        $this->settlementId = $settlement;
        $this->zoneId = (int) $row->zone_id ?: null;
        $this->academyId = (int) $row->academy_id ?: null;
        $this->current = ['zone' => $this->zoneId, 'academy' => $this->academyId];
        $this->incidentDate = (string) $row->incident_date;
        $this->description = (string) $row->description;
        $this->currentDocument = $row->document;

        return null;
    }

    public function updatedZoneId(): void
    {
        $this->academyId = null; // academies belong to a zone (S4)
    }

    protected function rules(): array
    {
        $query = app(StrikeSettlementQuery::class);
        $allowed = StaffAcademies::of(auth()->user());
        $zones = array_keys($query->zoneOptions($allowed));
        $academies = array_keys($query->academyOptions($allowed, $this->zoneId));
        if ($this->current['zone'] !== null && $this->zoneId === $this->current['zone']) {
            $zones[] = $this->current['zone'];
            $academies[] = $this->current['academy'];
        }

        return [
            'zoneId' => ['required', 'integer', Rule::in($zones)],
            'academyId' => ['required', 'integer', Rule::in(array_filter($academies))],
            'incidentDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'description' => ['required', 'string', 'max:5000', new StorableText],
            'document' => ['nullable', 'file', 'max:'.LegacyUploads::MAX_KB, new AllowedDocument],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['zoneId' => 'zone', 'academyId' => 'academy', 'incidentDate' => 'date'];
    }

    protected function messages(): array
    {
        return ['academyId.in' => 'Choose an academy of the selected zone.', 'incidentDate.before_or_equal' => 'The date cannot be in the future.'];
    }

    public function save(StrikeSettlements $strikes)
    {
        Gate::authorize('menu', 'add_strike_settlement');
        if ($this->settlementId !== null) { // still one of theirs (the kept zone and academy below are its own)
            app(StrikeSettlementQuery::class)->find($this->settlementId, StaffAcademies::of(auth()->user())) ?? abort(404);
        }
        $this->validate();

        if ($this->settlementId === null) {
            $strikes->create($this->zoneId, $this->academyId, $this->incidentDate, $this->description, $this->document, (int) auth()->id());
            $message = 'Record saved successfully';
        } else {
            try {
                $strikes->update($this->settlementId, $this->zoneId, $this->academyId, $this->incidentDate, $this->description, $this->document);
            } catch (RecordNotFoundException) {
                return redirect()->route('strike.index')
                    ->with('toast', ['message' => 'This strike was resolved meanwhile; it can no longer be edited.', 'tone' => 'info']);
            }
            $message = 'Record updated successfully';
        }

        return redirect()->route('strike.index')->with('toast', ['message' => $message, 'tone' => 'success']);
    }

    public function render(StrikeSettlementQuery $query)
    {
        $allowed = StaffAcademies::of(auth()->user());
        $zones = $query->zoneOptions($allowed);
        $academies = $query->academyOptions($allowed, $this->zoneId);
        if ($this->current['zone'] !== null && $this->zoneId === $this->current['zone']) {
            $zones[$this->current['zone']] ??= (DB::table('zone')->where('zone_id', $this->current['zone'])->value('zone') ?? 'Zone').' (inactive)';
            if ($this->current['academy'] !== null) {
                $academies[$this->current['academy']] ??= (DB::table('academy')->where('academy_id', $this->current['academy'])->value('academy') ?? 'Academy').' (inactive)';
            }
        }

        // Side panel: the chosen academy's strike history, the zone's while no academy is chosen, else everything
        // (always within the staff member's academies).
        $history = $query->history($allowed, $this->zoneId, $this->academyId);

        return view('livewire.strike.strike-form', [
            'zones' => $zones,
            'academies' => $academies,
            'history' => $history,
            'historyPlace' => match (true) {
                $this->academyId !== null => $academies[$this->academyId] ?? 'this academy',
                $this->zoneId !== null => $zones[$this->zoneId] ?? 'this zone',
                default => $allowed === null ? 'all academies' : 'your academies',
            },
            'historyAt' => $this->academyId !== null ? 'at' : ($this->zoneId !== null ? 'in' : 'across'),
        ])
            ->title($this->settlementId ? 'Edit strike' : 'Record a strike');
    }
}
