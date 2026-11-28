<?php

namespace App\Livewire\Seats;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Seats\SeatQuery;
use App\Services\Seats\SeatLimits;
use App\Services\Seats\SeatRefused;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Add / edit a limit (CI3 add_*_seat_control + save / update): one of the user's academies of the chosen zone; one limit per academy. */
#[Layout('layouts.app')]
class LimitForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public string $kind;

    #[Locked]
    public ?int $limitId = null;

    public ?int $zoneId = null;

    /** The edited limit's zone was not its academy's (CI3 never found such a limit); the academy's own zone is chosen. */
    #[Locked]
    public bool $zoneCorrected = false;

    public ?int $academyId = null;

    /** @var array<string, string> the kind's limit fields */
    public array $limits = [];

    protected function authorizeAccess(): void
    {
        SeatAccess::authorize($this->kind, $this->limitId === null ? 'add' : 'edit');
        if ($this->limitId !== null) {
            $limit = app(SeatQuery::class)->findLimit($this->kind, $this->limitId, SeatAccess::academies()) ?? abort(404);
            abort_unless(SeatLimits::editable($limit, SeatAccess::isAdmin()), 403); // M2: an approved limit is the admins'
        }
    }

    public function mount(SeatQuery $query, string $kind, ?int $id = null): void
    {
        $this->kind = $kind;
        $k = SeatQuery::kind($kind);
        $this->limitId = $id;
        $this->authorizeAccess();
        $this->limits = array_fill_keys(array_keys($k['fields']), '');
        if ($id === null) {
            return;
        }
        $row = $query->findLimit($kind, $id, SeatAccess::academies());
        $this->zoneId = (int) $row->zone_id ?: null;
        $this->academyId = (int) $row->academy_id ?: null;
        $ownZone = (int) \Illuminate\Support\Facades\DB::table('academy')->where('academy_id', $this->academyId)->orderByRaw('status = 1 DESC')->orderBy('id')->value('zone_id');
        if ($this->academyId && $ownZone && $ownZone !== $this->zoneId && isset($query->zoneChoices(SeatAccess::academies())[$ownZone])) {
            [$this->zoneId, $this->zoneCorrected] = [$ownZone, true];
        }
        foreach (array_keys($k['fields']) as $field) {
            $this->limits[$field] = (string) (int) $row->{$field};
        }
    }

    public function updatedZoneId(): void
    {
        $this->academyId = null;
    }

    protected function rules(): array
    {
        $query = app(SeatQuery::class);
        $rules = [
            'zoneId' => ['required', 'integer', Rule::in(array_keys($query->zoneChoices(SeatAccess::academies())))],
            'academyId' => ['required', 'integer', Rule::in(array_keys($this->zoneId ? $query->academyChoices(SeatAccess::academies(), $this->zoneId) : []))],
        ];
        foreach (array_keys(SeatQuery::kind($this->kind)['fields']) as $field) {
            $rules['limits.'.$field] = ['required', 'integer', 'min:0', 'max:99999'];
        }

        return $rules;
    }

    protected function messages(): array
    {
        return ['academyId.in' => 'Choose one of your academies in this zone.', 'limits.*.integer' => 'A whole number.', 'limits.*.required' => 'Enter the limit.'];
    }

    protected function validationAttributes(): array
    {
        return ['zoneId' => 'zone', 'academyId' => 'academy'];
    }

    public function save(SeatLimits $limits)
    {
        $this->authorizeAccess();
        $this->validate();
        try {
            $limits->save($this->kind, $this->limitId, ['zone_id' => $this->zoneId, 'academy_id' => $this->academyId] + $this->limits, SeatAccess::isAdmin());
        } catch (SeatRefused $e) {
            $this->addError('academyId', $e->getMessage());

            return null;
        } catch (RecordNotFoundException) {
            abort(404);
        }

        return redirect()->route('seats.'.$this->kind.'.index')->with('toast', ['message' => $this->limitId === null ? 'Limit added.' : 'Limit saved.', 'tone' => 'success']);
    }

    public function render(SeatQuery $query)
    {
        $k = SeatQuery::kind($this->kind);
        $academies = $this->zoneId ? $query->academyChoices(SeatAccess::academies(), $this->zoneId) : [];
        // only an academy offered here (the user's, in this zone): a sent id of another academy shows nothing
        $count = $this->academyId && isset($academies[$this->academyId]) ? collect($query->counts($this->kind, [$this->academyId]))->first() : null;

        return view('livewire.seats.limit-form', [
            'k' => $k,
            'zones' => $query->zoneChoices(SeatAccess::academies()),
            'academies' => $academies,
            'count' => $count,
        ])->title(($this->limitId ? 'Edit ' : 'Add ').strtolower($k['label']));
    }
}
