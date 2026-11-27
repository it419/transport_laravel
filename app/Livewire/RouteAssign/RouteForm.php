<?php

namespace App\Livewire\RouteAssign;

use App\Auth\StaffAcademies;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\RouteAssign\RouteAssignQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\RouteAssign\RouteRecords;
use App\Support\LegacyUploads;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Add / edit a route (CI3 Vehicleroute::vehicle_route_assign + vehicle_route_edit; decision RA2). */
#[Layout('layouts.app')]
class RouteForm extends Component
{
    use ReauthorizesOnUpdate;

    use WithFileUploads;

    #[Locked]
    public ?int $routeId = null;

    #[Locked]
    public ?string $currentDocument = null;

    public ?int $zoneId = null;

    public ?int $academyId = null;

    public ?int $subType = null;

    public string $routeName = '';

    public string $reason = '';

    public string $remarks = '';

    /** @var TemporaryUploadedFile|null */
    public $document = null;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', ['index', RouteList::GROUP]);
    }

    public function mount(RouteAssignQuery $query, ?int $route = null): void
    {
        $this->authorizeAccess();
        if ($route === null) {
            return;
        }
        $row = $query->find($route, StaffAcademies::of(auth()->user()));
        abort_if($row === null || (int) $row->status !== 1, 404);
        $this->routeId = $route;
        $this->zoneId = (int) $row->zone_id ?: null;
        $this->academyId = (int) $row->academy_id ?: null;
        $this->subType = (int) $row->vehicle_sub_type ?: null;
        $this->routeName = trim((string) $row->route_name);
        $this->reason = (string) $row->reason;
        $this->remarks = (string) $row->remarks;
        $this->currentDocument = $row->route_document ?: null;
    }

    public function updatedZoneId(): void
    {
        $this->academyId = null; // academies belong to a zone
    }

    protected function rules(): array
    {
        $query = app(RouteAssignQuery::class);
        $allowed = StaffAcademies::of(auth()->user());

        return [
            'zoneId' => ['required', 'integer', Rule::in(array_keys($query->zoneOptions($allowed)))],
            'academyId' => ['required', 'integer', Rule::in(array_keys($query->academyOptions($allowed, $this->zoneId)))],
            'subType' => ['required', 'integer', Rule::in(array_keys($query->typeOptions()))],
            'routeName' => ['bail', 'required', 'string', 'max:255', new StorableText, function ($a, $value, $fail) use ($query) {
                if ($this->subType && $this->academyId && $query->duplicate($this->subType, (string) $value, $this->zoneId, $this->academyId, $this->routeId) !== null) {
                    $fail('This route name already exists for this vehicle type in this academy.');
                }
            }],
            'reason' => ['nullable', Rule::in(array_keys(RouteAssignQuery::REASONS))],
            'remarks' => ['nullable', 'string', 'max:2000', new StorableText],
            'document' => ['nullable', 'file', 'extensions:jpg,jpeg,png,pdf', 'max:'.LegacyUploads::MAX_KB, new AllowedDocument],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['zoneId' => 'zone', 'academyId' => 'academy', 'subType' => 'vehicle type', 'routeName' => 'route name'];
    }

    protected function messages(): array
    {
        return ['academyId.in' => 'Choose one of your academies in the chosen zone.', 'document.extensions' => 'Upload a JPG, PNG or PDF.'];
    }

    public function save(RouteRecords $records)
    {
        Gate::authorize('menu', ['index', RouteList::GROUP]);
        $this->validate();
        $fields = ['zone_id' => $this->zoneId, 'academy_id' => $this->academyId, 'vehicle_sub_type' => $this->subType, 'route_name' => $this->routeName,
            'reason' => $this->reason, 'remarks' => $this->remarks];

        if ($this->routeId === null) {
            $records->create($fields, $this->document, (int) auth()->id());
        } else {
            $row = app(RouteAssignQuery::class)->find($this->routeId, StaffAcademies::of(auth()->user()));
            abort_if($row === null || (int) $row->status !== 1, 404);
            $records->update($this->routeId, $fields, $this->document);
        }

        return redirect()->route('routeassign.index')->with('toast', ['message' => $this->routeId ? 'Route updated.' : 'Route added.', 'tone' => 'success']);
    }

    public function render(RouteAssignQuery $query)
    {
        $allowed = StaffAcademies::of(auth()->user());

        return view('livewire.route-assign.route-form', [
            'zones' => $query->zoneOptions($allowed),
            'academies' => $this->zoneId ? $query->academyOptions($allowed, $this->zoneId) : [],
            'types' => $query->typeOptions(),
        ])->title($this->routeId ? 'Edit route' : 'Add route');
    }
}
