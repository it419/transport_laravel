<?php

namespace App\Livewire\Installments;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Installments\AdvanceQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Installments\AdvanceRefused;
use App\Services\Installments\Advances;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Add / edit an advance (CI3 Installments::add + edit): to a staff member (role, staff, reason), a vendor (vendor, one
 * of its vehicles, reason; "Advance Against Validation" also a validation bill) or an agency (agency, academy, reason).
 * Adding needs `add`, editing `edit_installments` and only before approval (IN3). Inspectors: vendor and agency advances
 * of their academies only (CI3).
 */
#[Layout('layouts.app')]
class AdvanceForm extends Component
{
    use ReauthorizesOnUpdate;

    use WithFileUploads;

    /** Each add emails four people: at most this many per person in 10 minutes. */
    public const SAVE_LIMIT = 20;

    #[Locked]
    public ?int $advanceId = null;

    #[Locked]
    public ?string $currentDocument = null;

    public string $advanceTo = '';

    public ?int $roleId = null;

    public ?int $staffId = null;

    public ?int $vendorId = null;

    public ?int $vehicleId = null;

    public ?int $agencyId = null;

    public ?int $academyId = null;

    public ?int $reasonId = null;

    public ?int $validationBillId = null;

    public string $amount = '';

    public string $installments = '';

    public string $remarks = '';

    /** @var TemporaryUploadedFile|null */
    public $document = null;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        AdvanceAccess::authorize($this->advanceId === null ? 'add' : 'edit_installments');
    }

    public function mount(AdvanceQuery $query, ?int $advance = null): void
    {
        $this->advanceId = $advance;
        $this->authorizeAccess();
        if ($advance === null) {
            return;
        }
        $row = $query->find($advance, AdvanceAccess::inspector()) ?? abort(404);
        abort_unless(Advances::editable($row), 403);
        $this->advanceId = $advance;
        $this->advanceTo = (string) $row->advance_to;
        foreach (['roleId' => 'role_id', 'staffId' => 'staff_id', 'vendorId' => 'vendor_id', 'vehicleId' => 'vehicle_id', 'agencyId' => 'agency_id',
            'academyId' => 'academy_id', 'reasonId' => 'reason_id'] as $property => $column) {
            $this->{$property} = (int) $row->{$column} ?: null;
        }
        $this->amount = (string) $row->advance_amount;
        $this->installments = (string) $row->no_of_installments;
        $this->remarks = (string) $row->remarks;
        $this->currentDocument = trim((string) $row->installment_document) !== '' ? (string) $row->installment_document : null;
    }

    public function updatedAdvanceTo(): void
    {
        $this->reasonId = null;
    }

    public function updatedRoleId(): void
    {
        $this->staffId = null;
    }

    public function updatedVendorId(): void
    {
        $this->vehicleId = null;
        $this->validationBillId = null;
    }

    public function updatedVehicleId(): void
    {
        $this->validationBillId = null;
    }

    /** @return array<string, string> */
    private function advanceTypes(): array
    {
        return AdvanceAccess::inspector() === null ? ['staff' => 'Staff', 'vendor' => 'Vendor', 'agency' => 'Agency'] : ['vendor' => 'Vendor', 'agency' => 'Agency'];
    }

    /** @return array<string, mixed> every choice the form offers now */
    private function choices(AdvanceQuery $query): array
    {
        $inspector = AdvanceAccess::inspector();
        $validation = $query->validationReasonId();

        return [
            'types' => $this->advanceTypes(),
            'roles' => $query->roleChoices(),
            'staff' => $this->roleId && isset($this->advanceTypes()['staff']) ? $query->staffChoices($this->roleId) : [],
            'vendors' => $vendors = $query->vendorChoices($inspector),
            'vehicles' => $vehicles = $this->vendorId && isset($vendors[$this->vendorId]) ? $query->vendorVehicles($this->vendorId, $inspector) : [],
            'agencies' => $query->agencyChoices(),
            'academies' => $query->academyChoices($inspector),
            'reasons' => in_array($this->advanceTo, ['staff', 'vendor', 'agency'], true) ? $query->reasons($this->advanceTo) : [],
            'needsBill' => $this->advanceTo === 'vendor' && $validation !== null && $this->reasonId === $validation,
            // only for a vehicle offered above (an inspector's academies)
            'bills' => $this->advanceTo === 'vendor' && $this->vehicleId && isset($vehicles[$this->vehicleId]) ? $query->validationBills($this->vendorId, $this->vehicleId) : [],
        ];
    }

    protected function rules(): array
    {
        $c = $this->choices(app(AdvanceQuery::class));
        $in = fn (array $options) => ['required', 'integer', Rule::in(array_keys($options))];
        $rules = [
            'advanceTo' => ['required', Rule::in(array_keys($c['types']))],
            'reasonId' => $in($c['reasons']),
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999', 'regex:/^\d+(\.\d{1,2})?$/'],
            'remarks' => ['required', 'string', 'max:2000', new StorableText],
            'document' => ['nullable', 'file', 'max:'.LegacyUploads::MAX_KB, 'extensions:pdf,jpg,jpeg,png', new AllowedDocument],
        ];

        return $rules + match ($this->advanceTo) {
            'staff' => ['roleId' => $in($c['roles']), 'staffId' => $in($c['staff']), 'installments' => ['required', 'integer', 'between:1,120']],
            'vendor' => ['vendorId' => $in($c['vendors']), 'vehicleId' => $in($c['vehicles']), 'installments' => ['required', 'integer', 'between:1,120']]
                + ($c['needsBill'] ? ['validationBillId' => $in($c['bills'])] : []),
            'agency' => ['agencyId' => $in($c['agencies']), 'academyId' => $in($c['academies'])],
            default => [],
        };
    }

    protected function messages(): array
    {
        return ['advanceTo.in' => 'Choose who the advance is for.', 'vehicleId.in' => 'Choose one of this vendor\'s vehicles.', 'reasonId.in' => 'Choose a reason for this kind of advance.',
            'amount.regex' => 'Enter the amount in rupees, up to two decimals.', 'validationBillId.in' => 'Choose a validation bill of this vehicle.'];
    }

    protected function validationAttributes(): array
    {
        return ['advanceTo' => 'advance to', 'roleId' => 'role', 'staffId' => 'staff member', 'vendorId' => 'vendor', 'vehicleId' => 'vehicle', 'agencyId' => 'agency',
            'academyId' => 'academy', 'reasonId' => 'reason', 'validationBillId' => 'validation bill', 'installments' => 'number of installments'];
    }

    public function save(Advances $advances, LegacyUploads $uploads)
    {
        AdvanceAccess::authorize($this->advanceId === null ? 'add' : 'edit_installments');
        if ($this->advanceId !== null) {
            $row = app(AdvanceQuery::class)->find($this->advanceId, AdvanceAccess::inspector()) ?? abort(404);
            abort_unless(Advances::editable($row), 403);
        }
        $this->validate();
        if ($this->advanceId === null) {
            if (\Illuminate\Support\Facades\RateLimiter::hit('advance-save:'.auth()->id(), 600) > self::SAVE_LIMIT) {
                $this->addError('amount', 'Too many advances added in a short time; wait a few minutes.');

                return null;
            }
            if (! Cache::add('advance-form-saved:'.$this->getId(), true, 300)) {
                return redirect()->route('installments.index'); // Save pressed twice: one advance per form
            }
        }
        $fields = ['advance_to' => $this->advanceTo, 'role_id' => $this->roleId, 'staff_id' => $this->staffId, 'vendor_id' => $this->vendorId,
            'vehicle_id' => $this->vehicleId, 'agency_id' => $this->agencyId, 'academy_id' => $this->academyId, 'reason_id' => $this->reasonId,
            'validation_bill_id' => $this->validationBillId, 'advance_amount' => $this->amount, 'no_of_installments' => (int) $this->installments, 'remarks' => $this->remarks];

        $file = null;
        try {
            $file = $this->document ? $uploads->store($this->document, Advances::FOLDER) : null;
            if ($this->advanceId === null) {
                $advances->create($fields, $file, (int) auth()->id());
            } else {
                $advances->update($this->advanceId, $fields, $file);
            }
        } catch (AdvanceRefused $e) {
            $file && $uploads->delete(Advances::FOLDER, $file);
            Cache::forget('advance-form-saved:'.$this->getId());
            $this->addError(str_contains($e->getMessage(), 'validation bill') ? 'validationBillId' : (str_contains($e->getMessage(), 'already active') ? 'reasonId' : 'amount'), $e->getMessage());

            return null;
        } catch (RecordNotFoundException) {
            abort(404);
        } catch (Throwable $e) {
            $file && $uploads->delete(Advances::FOLDER, $file);
            Cache::forget('advance-form-saved:'.$this->getId());

            throw $e;
        }

        return redirect()->route('installments.index')->with('toast', ['message' => $this->advanceId === null ? 'Advance added. It waits for approval.' : 'Advance saved.', 'tone' => 'success']);
    }

    public function render(AdvanceQuery $query)
    {
        return view('livewire.installments.advance-form', $this->choices($query))->title($this->advanceId ? 'Edit advance' : 'Add advance');
    }
}
