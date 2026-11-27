<?php

namespace App\Livewire\Generators;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Generators\GeneratorQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Generators\Generators;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/** Add / edit a generator (CI3 add_generator / edit_generator + save / update): the user's academies; documents kept unless replaced. */
#[Layout('layouts.app')]
class GeneratorForm extends Component
{
    use ReauthorizesOnUpdate;
    use WithFileUploads;

    #[Locked]
    public ?int $generatorId = null;

    /** @var array<string, string> the edited generator's documents */
    #[Locked]
    public array $current = [];

    public ?int $zoneId = null;

    public ?int $academyId = null;

    public string $engineNo = '';

    public string $generatorType = '';

    public string $manufacturingDate = '';

    public string $purchaseDate = '';

    public string $coolingType = '';

    public string $cylinders = '';

    public string $fuelType = '';

    public ?int $makerId = null;

    public ?int $kvaId = null;

    public string $average = '';

    public string $baseType = '';

    /** @var TemporaryUploadedFile|null */
    public $attachment = null;

    /** @var TemporaryUploadedFile|null */
    public $anotherAttachment = null;

    /** @var TemporaryUploadedFile|null */
    public $picture = null;

    private const UPLOADS = ['attachment' => 'attachment', 'anotherAttachment' => 'another_attachment', 'picture' => 'picture'];

    protected function authorizeAccess(): void
    {
        GeneratorAccess::authorize($this->generatorId === null ? 'add_generator' : 'edit_generator');
        if ($this->generatorId !== null) {
            app(GeneratorQuery::class)->findGenerator($this->generatorId, GeneratorAccess::academies()) ?? abort(404);
        }
    }

    public function mount(GeneratorQuery $query, ?int $generator = null): void
    {
        $this->generatorId = $generator;
        $this->authorizeAccess();
        if ($generator === null) {
            return;
        }
        $g = $query->findGenerator($generator, GeneratorAccess::academies());
        $this->zoneId = (int) $g->zone_id ?: null;
        $this->academyId = (int) $g->academy_id ?: null;
        $this->engineNo = (string) $g->engine_no;
        $this->generatorType = (string) $g->generator_type;
        $this->manufacturingDate = self::day($g->manufacturing_date);
        $this->purchaseDate = self::day($g->purchase_date);
        $this->coolingType = (string) $g->cooling_type;
        $this->cylinders = (string) $g->no_of_cylinders;
        $this->fuelType = (string) $g->fuel_type;
        $this->makerId = (int) $g->manufacturer_id ?: null;
        $this->kvaId = (int) $g->kva_id ?: null;
        $this->average = (string) $g->average;
        $this->baseType = (string) $g->base_type;
        $this->current = array_filter(['attachment' => (string) $g->attachment, 'another_attachment' => (string) $g->another_attachment, 'picture' => (string) $g->picture],
            fn ($v) => trim($v) !== '');
    }

    private static function day(?string $date): string
    {
        return $date && ! str_starts_with($date, '0000') ? substr($date, 0, 10) : '';
    }

    protected function rules(): array
    {
        $query = app(GeneratorQuery::class);
        $file = ['nullable', 'file', 'max:'.LegacyUploads::MAX_KB, 'extensions:pdf,jpg,jpeg,png', new AllowedDocument];

        return [
            'zoneId' => ['required', 'integer', Rule::in(array_keys($query->zoneChoices()))],
            'academyId' => ['required', 'integer', Rule::in(array_keys($query->academyChoices(GeneratorAccess::academies())))],
            'engineNo' => ['required', 'string', 'max:100', new StorableText],
            'generatorType' => ['required', Rule::in(array_keys(GeneratorQuery::TYPES))],
            'manufacturingDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'purchaseDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:manufacturingDate'],
            'coolingType' => ['required', Rule::in(array_keys(GeneratorQuery::COOLING))],
            'cylinders' => ['required', Rule::in(array_keys(GeneratorQuery::CYLINDERS))],
            'fuelType' => ['required', Rule::in(array_keys(GeneratorQuery::FUELS))],
            'makerId' => ['required', 'integer', Rule::in(array_keys($query->makerChoices()))],
            'kvaId' => ['required', 'integer', Rule::in(array_keys($query->kvaChoices()))],
            'average' => ['required', 'numeric', 'min:0', 'max:9999'],
            'baseType' => ['required', Rule::in(array_keys(GeneratorQuery::BASES))],
            'attachment' => $file, 'anotherAttachment' => $file, 'picture' => $file,
        ];
    }

    protected function messages(): array
    {
        return ['academyId.in' => 'Choose one of your academies.', 'purchaseDate.after_or_equal' => 'The purchase date cannot be before the manufacturing date.'];
    }

    protected function validationAttributes(): array
    {
        return ['zoneId' => 'zone', 'academyId' => 'academy', 'engineNo' => 'engine number', 'makerId' => 'manufacturer', 'kvaId' => 'kVA', 'cylinders' => 'number of cylinders',
            'anotherAttachment' => 'second attachment'];
    }

    public function save(Generators $generators, LegacyUploads $uploads)
    {
        $this->authorizeAccess();
        $this->validate();
        if ($this->generatorId === null && ! Cache::add('generator-form-saved:'.$this->getId(), true, 300)) {
            return redirect()->route('generators.index'); // Save pressed twice: one generator
        }
        $stored = [];
        try {
            foreach (self::UPLOADS as $property => $kind) {
                if ($this->{$property}) {
                    $stored[$kind] = $uploads->store($this->{$property}, 'generator/'.$kind);
                }
            }
            $generators->save($this->generatorId, ['zone_id' => $this->zoneId, 'academy_id' => $this->academyId, 'engine_no' => $this->engineNo,
                'generator_type' => $this->generatorType, 'manufacturing_date' => $this->manufacturingDate, 'purchase_date' => $this->purchaseDate,
                'cooling_type' => $this->coolingType, 'no_of_cylinders' => $this->cylinders, 'fuel_type' => $this->fuelType, 'manufacturer_id' => $this->makerId,
                'kva_id' => $this->kvaId, 'average' => $this->average, 'base_type' => $this->baseType], $stored, (int) auth()->id());
        } catch (Throwable $e) {
            foreach ($stored as $kind => $name) {
                $uploads->delete('generator/'.$kind, $name);
            }
            Cache::forget('generator-form-saved:'.$this->getId());
            if ($e instanceof RecordNotFoundException) {
                abort(404);
            }

            throw $e;
        }
        foreach ($generators->replaced() as [$folder, $name]) {
            $uploads->delete($folder, $name);
        }

        return redirect()->route('generators.index')->with('toast', ['message' => $this->generatorId === null ? 'Generator added.' : 'Generator saved.', 'tone' => 'success']);
    }

    public function render(GeneratorQuery $query)
    {
        return view('livewire.generators.generator-form', [
            'zones' => $query->zoneChoices(), // CI3 getZoneList: the "zone" table
            'academies' => $query->academyChoices(GeneratorAccess::academies()),
            'makers' => $query->makerChoices(),
            'kvas' => $query->kvaChoices(),
        ])->title($this->generatorId ? 'Edit generator' : 'Add generator');
    }
}
