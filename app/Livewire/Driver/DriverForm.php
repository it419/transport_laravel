<?php

namespace App\Livewire\Driver;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Driver\DriverQuery;
use App\Rules\AllowedDocument;
use App\Services\Continue\ContinueRequests;
use App\Services\Driver\DriverRefused;
use App\Services\Driver\Drivers;
use App\Services\Driver\LicenceLookups;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Add / edit a driver (CI3 add_driver / edit_driver + savedriver / updatedriver). Add: the licence number and date of
 * birth are looked up at the licence service from the server first (DR1), the page shows what came back, and the
 * driver's details are saved as it gave them; one licence number once. Edit: what CI3's edit changed (zone, academy,
 * transport validity, mobile, Aadhaar, documents). Aadhaar 12 digits and mobile 10 (an edit may keep a saved value);
 * the licence and Aadhaar documents PDF only (CI3's server rule), the photo JPG / PNG; on add CI3's five documents are
 * required; documents kept unless replaced.
 */
#[Layout('layouts.app')]
class DriverForm extends Component
{
    use ReauthorizesOnUpdate;
    use WithFileUploads;

    /** Documents required on add (CI3's form). */
    public const REQUIRED_ON_ADD = ['dl_document', 'adhaar_document', 'police_verification_document', 'driver_performa', 'gate_entry'];

    public const PDF_ONLY = ContinueRequests::TYPES['driver']['pdf_only'];

    /** How long a lookup's result waits for the save. */
    public const LOOKUP_MINUTES = 30;

    #[Locked]
    public ?int $driverId = null;

    /** @var array<string, mixed> the edited driver's saved values that a rule may let through unchanged */
    #[Locked]
    public array $saved = [];

    /** @var array<string, string> what the lookup found, shown (the full result, with the photo, waits in the cache) */
    #[Locked]
    public array $found = [];

    public string $licence = '';

    public string $dob = '';

    public ?int $zoneId = null;

    public ?int $academyId = null;

    public string $transportDoe = '';

    public string $mobile = '';

    public string $aadhaar = '';

    /** @var array<string, mixed> document column => upload */
    public array $documents = [];

    protected function authorizeAccess(): void
    {
        DriverAccess::authorize($this->driverId === null ? 'add_driver' : 'edit_driver');
        if ($this->driverId !== null) {
            $row = app(DriverQuery::class)->find($this->driverId, DriverAccess::academies()) ?? abort(404);
            abort_if((int) $row->is_deleted === 1, 404);
        }
    }

    public function mount(DriverQuery $query, ?int $id = null): void
    {
        $this->driverId = $id;
        $this->authorizeAccess();
        if ($id === null) {
            return;
        }
        $d = $query->find($id, DriverAccess::academies());
        $this->licence = trim((string) $d->license_number);
        $this->dob = trim((string) $d->dob);
        $this->zoneId = (int) $d->zone_id ?: null;
        $this->academyId = (int) $d->academy_id ?: null;
        $this->transportDoe = trim((string) $d->transport_doe);
        $this->mobile = trim((string) $d->contact_number);
        $this->aadhaar = trim((string) $d->adhaar_number);
        $this->saved = ['approved' => (int) $d->driver_approval_status === 1,
            'aadhaar' => $this->aadhaar, 'mobile' => $this->mobile, 'transportDoe' => $this->transportDoe, 'zone' => $this->zoneId, 'academy' => $this->academyId,
            'name' => (string) $d->name,
            'documents' => collect(ContinueRequests::TYPES['driver']['documents'])->keys()->mapWithKeys(fn ($k) => [$k => trim((string) $d->{$k})])->filter()->all()];
    }

    public function updatedZoneId(): void
    {
        $this->academyId = null;
    }

    /** A changed licence number or date of birth needs a new lookup. */
    public function updated(string $property): void
    {
        if ($this->driverId === null && in_array($property, ['licence', 'dob'], true) && $this->found !== []) {
            $this->found = [];
            Cache::forget($this->lookupKey());
        }
    }

    private function lookupKey(): string
    {
        return 'driver-form-lookup:'.$this->getId();
    }

    public function lookUp(LicenceLookups $lookups, Drivers $drivers): void
    {
        abort_unless($this->driverId === null, 404);
        $this->authorizeAccess();
        $this->found = [];
        $this->validate([
            'licence' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9 \-\/]+$/'],
            'dob' => ['required', 'date_format:Y-m-d', 'before:today'],
        ], ['licence.regex' => 'Letters, digits, spaces, - and / only.'], ['dob' => 'date of birth']);
        if ($drivers->licenceTaken($this->licence, null)) {
            $this->addError('licence', 'Another driver already has this licence number.');

            return;
        }
        $result = $lookups->lookUp($this->licence, $this->dob, (int) auth()->id());
        if (! $result->found) {
            $this->addError('licence', $result->message);

            return;
        }
        if (Drivers::licenceKey($result->columns['license_number'] ?? '') !== Drivers::licenceKey($this->licence)) {
            $this->addError('licence', 'The licence service answered for another licence number. Check the number and try again.');

            return;
        }
        if ($drivers->licenceTaken($result->columns['license_number'] ?? '', null)) {
            $this->addError('licence', 'Another driver already has this licence number ('.$result->columns['license_number'].').');

            return;
        }
        Cache::put($this->lookupKey(), $result->columns, now()->addMinutes(self::LOOKUP_MINUTES));
        $this->found = collect($result->columns)->only(['license_number', 'name', 'father_or_husband_name', 'dob', 'gender', 'transport_doe', 'doe', 'vehicle_classes',
            'permanent_address', 'state', 'has_image'])->map(fn ($v) => (string) $v)->all();
    }

    /** An edit may keep a saved value that today's rule would refuse. */
    private function keeps(string $field, string $value): bool
    {
        return $this->driverId !== null && $value === ($this->saved[$field] ?? null);
    }

    protected function rules(): array
    {
        $query = app(DriverQuery::class);
        $academies = DriverAccess::academies();
        $zones = array_keys($query->zoneChoices($academies));
        $academyChoices = array_filter([...array_keys($this->zoneId ? $query->academyChoices($academies, $this->zoneId) : []),
            $this->zoneId === ($this->saved['zone'] ?? null) ? ($this->saved['academy'] ?? null) : null]);
        $rules = [
            'zoneId' => ['required', 'integer', Rule::in(array_filter([...$zones, $this->saved['zone'] ?? null]))],
            'academyId' => ['required', 'integer', Rule::in($academyChoices)],
            'aadhaar' => [$this->keeps('aadhaar', $this->aadhaar) ? 'nullable' : 'required', 'string', $this->keeps('aadhaar', $this->aadhaar) ? 'max:100' : 'regex:/^\d{12}$/'],
            'mobile' => [$this->keeps('mobile', $this->mobile) ? 'nullable' : 'required', 'string', $this->keeps('mobile', $this->mobile) ? 'max:100' : 'regex:/^\d{10}$/'],
        ];
        if ($this->driverId !== null) {
            $rules['transportDoe'] = $this->keeps('transportDoe', $this->transportDoe) ? ['nullable', 'string', 'max:100'] : ['required', 'date_format:Y-m-d'];
        }
        foreach (ContinueRequests::TYPES['driver']['documents'] as $column => [, , $imageOnly]) {
            $required = $this->driverId === null && in_array($column, self::REQUIRED_ON_ADD, true);
            $types = match (true) {
                in_array($column, self::PDF_ONLY, true) => 'pdf',
                $imageOnly => 'jpg,jpeg,png',
                default => 'pdf,jpg,jpeg,png',
            };
            $rules['documents.'.$column] = [$required ? 'required' : 'nullable', 'file', 'max:'.LegacyUploads::MAX_KB, 'extensions:'.$types, new AllowedDocument];
        }

        return $rules;
    }

    protected function messages(): array
    {
        return [
            'academyId.in' => 'Choose one of your academies in this zone.', 'aadhaar.regex' => 'The Aadhaar number has 12 digits.', 'mobile.regex' => 'The mobile number has 10 digits.',
            'documents.dl_document.extensions' => 'Upload the driving licence as a PDF.', 'documents.adhaar_document.extensions' => 'Upload the Aadhaar as a PDF.',
            'documents.any_other_driver_document.extensions' => 'The photo is a JPG or PNG.', 'documents.*.required' => 'This document is required.',
        ];
    }

    protected function validationAttributes(): array
    {
        return ['zoneId' => 'zone', 'academyId' => 'academy', 'transportDoe' => 'transport licence validity'];
    }

    public function save(Drivers $drivers, LegacyUploads $uploads)
    {
        $this->authorizeAccess();
        $lookup = $this->driverId === null ? Cache::get($this->lookupKey()) : null;
        if ($this->driverId === null && ! is_array($lookup)) {
            $this->found = [];
            $this->addError('licence', 'Look the licence up first.');

            return null;
        }
        $this->validate();
        $guard = 'driver-form-saved:'.$this->getId();
        if ($this->driverId === null && ! Cache::add($guard, true, 300)) {
            return redirect()->route('driver.index'); // Save pressed twice: one driver
        }
        $docs = ContinueRequests::TYPES['driver']['documents'];
        $stored = [];
        try {
            foreach ($docs as $column => [, $folder]) {
                if (! empty($this->documents[$column])) {
                    $stored[$column] = $uploads->store($this->documents[$column], $folder);
                }
            }
            $f = ['zone_id' => $this->zoneId, 'academy_id' => $this->academyId, 'contact_number' => $this->mobile, 'adhaar_number' => $this->aadhaar,
                'transport_doe' => $this->transportDoe];
            if ($this->driverId === null) {
                $drivers->add($f, $lookup, $stored, (int) auth()->id());
                Cache::forget($this->lookupKey());
            } else {
                $drivers->update($this->driverId, $f, $stored, (int) auth()->id());
            }
        } catch (Throwable $e) {
            foreach ($stored as $column => $name) {
                $uploads->delete($docs[$column][1], $name);
            }
            Cache::forget($guard);
            if ($e instanceof DriverRefused) {
                $this->addError(str_contains($e->getMessage(), 'licence') ? 'licence' : 'mobile', $e->getMessage());

                return null;
            }
            if ($e instanceof RecordNotFoundException) {
                abort(404);
            }

            throw $e;
        }

        if ($this->driverId !== null) {
            return redirect()->route('driver.show', $this->driverId)->with('toast', ['message' => 'Driver saved.', 'tone' => 'success']);
        }

        return redirect()->route(DriverAccess::allows('assign_driver') ? 'driver.assign' : 'driver.index')
            ->with('toast', ['message' => 'Driver added. He can be put on a vehicle once approved.', 'tone' => 'success']);
    }

    /** @return array<int, string> the zone's active academies of the user's, plus the edited driver's own when it is no longer active */
    private function academyOptions(DriverQuery $query, ?array $academies): array
    {
        $options = $this->zoneId ? $query->academyChoices($academies, $this->zoneId) : [];
        $own = $this->saved['academy'] ?? null;
        if ($own && $this->zoneId === ($this->saved['zone'] ?? null) && ! isset($options[$own])) {
            $options[$own] = (DB::table('academy')->where('academy_id', $own)->orderBy('id')->value('academy') ?? 'Academy '.$own).' (inactive)';
        }

        return $options;
    }

    public function render(DriverQuery $query)
    {
        $academies = DriverAccess::academies();
        $zones = $query->zoneChoices($academies);
        if (($this->saved['zone'] ?? null) && ! isset($zones[$this->saved['zone']])) {
            $zones[$this->saved['zone']] = 'Zone '.$this->saved['zone'];
        }

        return view('livewire.driver.driver-form', [
            'zones' => $zones,
            'academies' => $this->academyOptions($query, $academies),
            'docs' => ContinueRequests::TYPES['driver']['documents'],
            'lookupLimit' => LicenceLookups::LIMIT,
        ])->title($this->driverId ? 'Edit driver' : 'Add driver');
    }
}
