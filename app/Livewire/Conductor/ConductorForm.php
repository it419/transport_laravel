<?php

namespace App\Livewire\Conductor;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Conductor\ConductorQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Conductor\ConductorRefused;
use App\Services\Conductor\Conductors;
use App\Services\Continue\ContinueRequests;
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
 * Add / edit a conductor (CI3 add_conductor / edit_conductor + saveconductor / updateconductor): a zone and academy of
 * the user's; Aadhaar 12 digits and mobile 10 (an edit may keep a saved value that is not); one Aadhaar once; the
 * Aadhaar document PDF only, the photo JPG / PNG only; on add the character certificate, performa and gate entry are
 * required (CI3's form); documents kept unless replaced.
 */
#[Layout('layouts.app')]
class ConductorForm extends Component
{
    use ReauthorizesOnUpdate;
    use WithFileUploads;

    public const GENDERS = ['Male' => 'Male', 'Female' => 'Female'];

    /** Documents required on add (CI3's form). */
    public const REQUIRED_ON_ADD = ['character_certificate', 'conductor_performa', 'gate_entry'];

    #[Locked]
    public ?int $conductorId = null;

    /** @var array<string, mixed> the edited conductor's saved values that a rule may let through unchanged */
    #[Locked]
    public array $saved = [];

    public ?int $zoneId = null;

    public ?int $academyId = null;

    public string $aadhaar = '';

    public string $name = '';

    public string $fatherName = '';

    public string $age = '';

    public string $gender = '';

    public string $mobile = '';

    public string $address = '';

    /** @var array<string, mixed> document column => upload */
    public array $documents = [];

    protected function authorizeAccess(): void
    {
        ConductorAccess::authorize($this->conductorId === null ? 'add_conductor' : 'edit_conductor');
        if ($this->conductorId !== null) {
            $row = app(ConductorQuery::class)->find($this->conductorId, ConductorAccess::academies()) ?? abort(404);
            abort_if((int) $row->is_deleted === 1, 404);
        }
    }

    public function mount(ConductorQuery $query, ?int $id = null): void
    {
        $this->conductorId = $id;
        $this->authorizeAccess();
        if ($id === null) {
            return;
        }
        $c = $query->find($id, ConductorAccess::academies());
        $this->zoneId = (int) $c->zone_id ?: null;
        $this->academyId = (int) $c->academy_id ?: null;
        $this->aadhaar = trim((string) $c->conductor_adhaar_number);
        $this->name = (string) $c->conductor_name;
        $this->fatherName = (string) $c->conductor_father_name;
        $this->age = trim((string) $c->conductor_age);
        $this->gender = trim((string) $c->gender);
        $this->mobile = trim((string) $c->conductor_mobile_number);
        $this->address = (string) $c->conductor_address;
        $this->saved = ['approved' => (int) $c->conductor_approval_status === 1,
            'aadhaar' => $this->aadhaar, 'mobile' => $this->mobile, 'age' => $this->age, 'gender' => $this->gender, 'father' => $this->fatherName,
            'zone' => $this->zoneId, 'academy' => $this->academyId,
            'documents' => collect(ContinueRequests::TYPES['conductor']['documents'])->keys()->mapWithKeys(fn ($k) => [$k => trim((string) $c->{$k})])->filter()->all()];
    }

    public function updatedZoneId(): void
    {
        $this->academyId = null;
    }

    /** An edit may keep a saved value that today's rule would refuse (137 Aadhaar and 217 mobile numbers do not fit). */
    private function keeps(string $field, string $value): bool
    {
        return $this->conductorId !== null && $value === ($this->saved[$field] ?? null);
    }

    protected function rules(): array
    {
        $query = app(ConductorQuery::class);
        $academies = ConductorAccess::academies();
        $zones = array_keys($query->zoneChoices($academies));
        // an edit may keep the saved academy even if it has since been made inactive
        $academyChoices = array_filter([...array_keys($this->zoneId ? $query->academyChoices($academies, $this->zoneId) : []),
            $this->zoneId === ($this->saved['zone'] ?? null) ? ($this->saved['academy'] ?? null) : null]);
        $rules = [
            'zoneId' => ['required', 'integer', Rule::in(array_filter([...$zones, $this->saved['zone'] ?? null]))],
            'academyId' => ['required', 'integer', Rule::in($academyChoices)],
            'aadhaar' => [$this->keeps('aadhaar', $this->aadhaar) ? 'nullable' : 'required', 'string', $this->keeps('aadhaar', $this->aadhaar) ? 'max:100' : 'regex:/^\d{12}$/'],
            'name' => ['required', 'string', 'max:100', new StorableText],
            'fatherName' => [$this->keeps('father', $this->fatherName) ? 'nullable' : 'required', 'string', 'max:100', new StorableText],
            'age' => [$this->keeps('age', $this->age) ? 'nullable' : 'required', 'string', $this->keeps('age', $this->age) ? 'max:100' : 'regex:/^\d{2}$/'],
            'gender' => $this->keeps('gender', $this->gender) ? ['nullable', 'string', 'max:111'] : ['required', 'string', Rule::in(array_keys(self::GENDERS))],
            'mobile' => [$this->keeps('mobile', $this->mobile) ? 'nullable' : 'required', 'string', $this->keeps('mobile', $this->mobile) ? 'max:100' : 'regex:/^\d{10}$/'],
            'address' => ['nullable', 'string', 'max:500', new StorableText],
        ];
        foreach (ContinueRequests::TYPES['conductor']['documents'] as $column => [, , $imageOnly]) {
            $required = $this->conductorId === null && in_array($column, self::REQUIRED_ON_ADD, true);
            $types = match (true) {
                $column === 'conductor_adhaar_document' => 'pdf',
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
            'age.regex' => 'The age in years, two digits.', 'documents.conductor_adhaar_document.extensions' => 'Upload the Aadhaar as a PDF.',
            'documents.any_other_conductor_document.extensions' => 'The photo is a JPG or PNG.', 'documents.*.required' => 'This document is required.',
        ];
    }

    protected function validationAttributes(): array
    {
        return ['zoneId' => 'zone', 'academyId' => 'academy', 'fatherName' => "father's name"];
    }

    public function save(Conductors $conductors, LegacyUploads $uploads)
    {
        $this->authorizeAccess();
        $this->validate();
        $guard = 'conductor-form-saved:'.$this->getId();
        if ($this->conductorId === null && ! Cache::add($guard, true, 300)) {
            return redirect()->route('conductor.index'); // Save pressed twice: one conductor
        }
        $docs = ContinueRequests::TYPES['conductor']['documents'];
        $stored = [];
        try {
            foreach ($docs as $column => [, $folder]) {
                if (! empty($this->documents[$column])) {
                    $stored[$column] = $uploads->store($this->documents[$column], $folder);
                }
            }
            $f = ['zone_id' => $this->zoneId, 'academy_id' => $this->academyId, 'conductor_adhaar_number' => $this->aadhaar, 'conductor_name' => $this->name,
                'conductor_father_name' => $this->fatherName, 'conductor_age' => $this->age, 'gender' => $this->gender, 'conductor_mobile_number' => $this->mobile,
                'conductor_address' => $this->address];
            $this->conductorId === null ? $conductors->add($f, $stored, (int) auth()->id()) : $conductors->update($this->conductorId, $f, $stored, (int) auth()->id());
        } catch (Throwable $e) {
            foreach ($stored as $column => $name) {
                $uploads->delete($docs[$column][1], $name);
            }
            Cache::forget($guard);
            if ($e instanceof ConductorRefused) {
                $this->addError(str_contains($e->getMessage(), 'Aadhaar') ? 'aadhaar' : 'name', $e->getMessage());

                return null;
            }
            if ($e instanceof RecordNotFoundException) {
                abort(404);
            }

            throw $e;
        }

        if ($this->conductorId !== null) {
            return redirect()->route('conductor.show', $this->conductorId)->with('toast', ['message' => 'Conductor saved.', 'tone' => 'success']);
        }

        return redirect()->route(ConductorAccess::allows('assign_conductor') ? 'conductor.assign' : 'conductor.index')
            ->with('toast', ['message' => 'Conductor added. He can be put on a vehicle once approved.', 'tone' => 'success']);
    }

    /** @return array<int, string> the zone's active academies of the user's, plus the edited conductor's own when it is no longer active */
    private function academyOptions(ConductorQuery $query, ?array $academies): array
    {
        $options = $this->zoneId ? $query->academyChoices($academies, $this->zoneId) : [];
        $own = $this->saved['academy'] ?? null;
        if ($own && $this->zoneId === ($this->saved['zone'] ?? null) && ! isset($options[$own])) {
            $options[$own] = (DB::table('academy')->where('academy_id', $own)->orderBy('id')->value('academy') ?? 'Academy '.$own).' (inactive)';
        }

        return $options;
    }

    public function render(ConductorQuery $query)
    {
        $academies = ConductorAccess::academies();
        $zones = $query->zoneChoices($academies);
        if (($this->saved['zone'] ?? null) && ! isset($zones[$this->saved['zone']])) {
            $zones[$this->saved['zone']] = 'Zone '.$this->saved['zone'];
        }
        $genders = self::GENDERS + (($this->saved['gender'] ?? '') !== '' && ! isset(self::GENDERS[$this->saved['gender']]) ? [$this->saved['gender'] => $this->saved['gender'].' (as saved)'] : []);

        return view('livewire.conductor.conductor-form', [
            'zones' => $zones,
            'academies' => $this->academyOptions($query, $academies),
            'genders' => $genders,
            'docs' => ContinueRequests::TYPES['conductor']['documents'],
        ])->title($this->conductorId ? 'Edit conductor' : 'Add conductor');
    }
}
