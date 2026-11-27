<?php

namespace App\Livewire\Generators;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Generators\GeneratorQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Generators\GeneratorBills;
use App\Services\Generators\GeneratorRefused;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Add / edit a generator bill (CI3 add_ / edit_generator_bill + savegeneratorbill / updategeneratorbill): one of the
 * user's generators; lines of quantity and amount, the rate and totals worked out (GN2); editable until the inspector
 * approves (GN3); documents kept unless replaced.
 */
#[Layout('layouts.app')]
class BillForm extends Component
{
    use ReauthorizesOnUpdate;
    use WithFileUploads;

    public const MAX_LINES = 50;

    public const MAX_AMOUNT = 99999999.99; // decimal(10,2)

    public const SAVE_LIMIT = 30;

    #[Locked]
    public ?int $billId = null;

    /** @var array<string, string> the edited bill's documents */
    #[Locked]
    public array $current = [];

    /** @var list<array{materialId: int, quantity: string, amount: string, rate: float}> the edited bill's lines as loaded: an unchanged line keeps its rate */
    #[Locked]
    public array $original = [];

    /** @var array{agency: ?int, materials: list<int>} the edited bill's agency and materials: offered even when inactive */
    #[Locked]
    public array $kept = ['agency' => null, 'materials' => []];

    public ?int $generatorId = null;

    public ?int $workTypeId = null;

    public ?int $subWorkTypeId = null;

    public ?int $agencyId = null;

    public string $estimateTitle = '';

    public string $billNumber = '';

    public string $billDate = '';

    public string $paymentMode = '';

    public string $lastMeterReading = '';

    public string $meterReading = '';

    public string $expenseWorkType = '';

    public string $expenseGenerator = '';

    /** @var list<array{materialId: ?int, quantity: string, amount: string, remarks: string}> */
    public array $lines = [];

    /** @var TemporaryUploadedFile|null */
    public $billCopy = null;

    /** @var TemporaryUploadedFile|null */
    public $logBookCopy = null;

    /** @var TemporaryUploadedFile|null */
    public $otherDocument = null;

    private const UPLOADS = ['billCopy' => 'bill_copy', 'logBookCopy' => 'log_book_copy', 'otherDocument' => 'anyother_document'];

    protected function authorizeAccess(): void
    {
        GeneratorAccess::authorize($this->billId === null ? 'add_generator_bill' : 'edit_generator_bill');
        if ($this->billId !== null) {
            $bill = app(GeneratorQuery::class)->findBill($this->billId, GeneratorAccess::academies()) ?? abort(404);
            abort_unless(GeneratorBills::editable($bill), 403);
        }
    }

    public function mount(GeneratorQuery $query, ?int $bill = null): void
    {
        $this->billId = $bill;
        $this->authorizeAccess();
        $this->billDate = now()->toDateString();
        if ($bill === null) {
            $generator = request()->integer('generator') ?: null;
            $this->generatorId = $generator !== null && isset($query->generatorChoices(GeneratorAccess::academies())[$generator]) ? $generator : null;
            $this->addLine();

            return;
        }
        $b = $query->findBill($bill, GeneratorAccess::academies());
        $this->generatorId = (int) $b->generator_id;
        $this->workTypeId = (int) $b->work_type_id ?: null;
        $this->subWorkTypeId = (int) $b->sub_work_type_id ?: null;
        $this->agencyId = (int) $b->agency_id ?: null;
        $this->estimateTitle = (string) $b->estimate_title;
        $this->billNumber = (string) $b->bill_number;
        $this->billDate = $b->bill_date && ! str_starts_with((string) $b->bill_date, '0000') ? (string) $b->bill_date : '';
        $this->paymentMode = (string) $b->payment_mode;
        $this->lastMeterReading = (int) $b->last_meter_reading ? (string) $b->last_meter_reading : '';
        $this->meterReading = (int) $b->meter_reading ? (string) $b->meter_reading : '';
        $this->expenseWorkType = (float) $b->total_expense_in_this_work_type ? (string) $b->total_expense_in_this_work_type : '';
        $this->expenseGenerator = (float) $b->total_expense_on_generator ? (string) $b->total_expense_on_generator : '';
        $lines = $query->lines($bill);
        $this->lines = array_map(fn ($l) => ['materialId' => $l['material_id'] ?: null, 'quantity' => rtrim(rtrim(number_format($l['quantity'], 2, '.', ''), '0'), '.'),
            'amount' => number_format($l['amount'], 2, '.', ''), 'remarks' => $l['remarks']], $lines);
        $this->original = array_map(fn ($line, $l) => ['materialId' => (int) $line['materialId'], 'quantity' => $line['quantity'], 'amount' => $line['amount'], 'rate' => $l['rate']],
            $this->lines, $lines);
        if ($this->lines === []) {
            $this->addLine();
        }
        $this->kept = ['agency' => $this->agencyId, 'materials' => array_values(array_filter(array_column($lines, 'material_id')))];
        $this->current = array_filter(['bill_copy' => (string) $b->bill_copy, 'log_book_copy' => (string) $b->log_book_copy, 'anyother_document' => (string) $b->anyother_document],
            fn ($v) => trim($v) !== '');
    }

    public function updatedWorkTypeId(): void
    {
        $this->subWorkTypeId = null;
    }

    public function addLine(): void
    {
        if (count($this->lines) < self::MAX_LINES) {
            $this->lines[] = ['materialId' => null, 'quantity' => '', 'amount' => '', 'remarks' => ''];
        }
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
        if ($this->lines === []) {
            $this->addLine();
        }
    }

    /** @return array<string, mixed> */
    private function choices(GeneratorQuery $query): array
    {
        $agencies = $query->agencyChoices();
        if ($this->kept['agency'] && ! isset($agencies[$this->kept['agency']])) {
            $agencies[$this->kept['agency']] = (DB::table('agency')->where('agency_id', $this->kept['agency'])->value('agency_name') ?? 'Missing agency').' (inactive)';
        }
        $materials = array_map(fn ($m) => $m['label'], $query->materialChoices());
        foreach ($this->kept['materials'] as $id) {
            if (! isset($materials[$id])) {
                $materials[$id] = (DB::table('material')->where('material_id', $id)->value('material_name') ?? 'Missing material').' (inactive)';
            }
        }

        return [
            'generators' => $query->generatorChoices(GeneratorAccess::academies()),
            'workTypes' => $query->workTypeChoices(),
            'subWorkTypes' => $this->workTypeId ? $query->subWorkTypeChoices($this->workTypeId) : [],
            'agencies' => $agencies,
            'materials' => $materials,
        ];
    }

    protected function rules(): array
    {
        $c = $this->choices(app(GeneratorQuery::class));
        $money = ['nullable', 'regex:/^\d+(\.\d{1,2})?$/', 'numeric', 'max:'.self::MAX_AMOUNT];
        $file = ['nullable', 'file', 'max:'.LegacyUploads::MAX_KB, 'extensions:pdf,jpg,jpeg,png', new AllowedDocument];

        return [
            'generatorId' => ['required', 'integer', Rule::in(array_keys($c['generators']))],
            'workTypeId' => ['required', 'integer', Rule::in(array_keys($c['workTypes']))],
            'subWorkTypeId' => [$c['subWorkTypes'] === [] ? 'nullable' : 'required', 'nullable', 'integer', Rule::in(array_keys($c['subWorkTypes']))],
            'agencyId' => ['required', 'integer', Rule::in(array_keys($c['agencies']))],
            'estimateTitle' => ['required', 'string', 'max:255', new StorableText],
            'billNumber' => ['required', 'string', 'max:255', new StorableText],
            'billDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:2015-01-01'],
            'paymentMode' => ['nullable', Rule::in(array_keys(GeneratorQuery::PAYMENT_MODES))],
            'lastMeterReading' => ['nullable', 'integer', 'min:0', 'max:99999999'],
            'meterReading' => ['nullable', 'integer', 'min:0', 'max:99999999'],
            'expenseWorkType' => $money,
            'expenseGenerator' => $money,
            'lines' => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            'lines.*' => ['array'],
            'lines.*.materialId' => ['required', 'integer', Rule::in(array_keys($c['materials']))],
            'lines.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'numeric', 'gt:0', 'max:9999999'],
            'lines.*.amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'numeric', 'gt:0', 'max:'.self::MAX_AMOUNT],
            'lines.*.remarks' => ['nullable', 'string', 'max:500', new StorableText],
            'billCopy' => $file, 'logBookCopy' => $file, 'otherDocument' => $file,
        ];
    }

    protected function messages(): array
    {
        return ['generatorId.in' => 'Choose one of your academies\' generators.', 'lines.*.materialId.required' => 'Choose a material.',
            'lines.*.quantity.regex' => 'A number above zero, up to 2 decimals.', 'lines.*.amount.regex' => 'An amount in rupees, up to 2 decimals.',
            'lines.*.quantity.gt' => 'Above zero.', 'lines.*.amount.gt' => 'Above zero.', 'subWorkTypeId.required' => 'Choose the sub work type.'];
    }

    protected function validationAttributes(): array
    {
        return ['generatorId' => 'generator', 'workTypeId' => 'work type', 'subWorkTypeId' => 'sub work type', 'agencyId' => 'agency', 'billNumber' => 'bill number',
            'billDate' => 'bill date', 'estimateTitle' => 'estimate title', 'meterReading' => 'meter reading', 'lastMeterReading' => 'last meter reading',
            'expenseWorkType' => 'expense in this work type', 'expenseGenerator' => 'expense on the generator', 'billCopy' => 'bill copy', 'logBookCopy' => 'log book copy'];
    }

    public function save(GeneratorBills $bills, LegacyUploads $uploads)
    {
        $this->authorizeAccess();
        $this->validate();
        $total = array_sum(array_map(fn ($l) => (float) $l['amount'], $this->lines));
        if ($total > self::MAX_AMOUNT) {
            $this->addError('lines', 'The bill\'s total is too large.');

            return null;
        }
        if ($this->billId === null) {
            if (RateLimiter::hit('generator-bill-save:'.auth()->id(), 600) > self::SAVE_LIMIT) {
                $this->addError('billNumber', 'Too many bills added in a short time; wait a few minutes.');

                return null;
            }
            if (! Cache::add('generator-bill-saved:'.$this->getId(), true, 300)) {
                return redirect()->route('generators.bills.index'); // Save pressed twice: one bill
            }
        }
        $stored = [];
        try {
            foreach (self::UPLOADS as $property => $kind) {
                if ($this->{$property}) {
                    $stored[$kind] = $uploads->store($this->{$property}, 'generator/'.$kind);
                }
            }
            $bills->save($this->billId, ['generator_id' => $this->generatorId, 'work_type_id' => $this->workTypeId, 'sub_work_type_id' => $this->subWorkTypeId,
                'agency_id' => $this->agencyId, 'estimate_title' => $this->estimateTitle, 'bill_number' => $this->billNumber, 'bill_date' => $this->billDate,
                'payment_mode' => $this->paymentMode, 'last_meter_reading' => $this->lastMeterReading, 'meter_reading' => $this->meterReading,
                'total_expense_in_this_work_type' => $this->expenseWorkType, 'total_expense_on_generator' => $this->expenseGenerator,
                'lines' => $this->linesWithKeptRates()], $stored, (int) auth()->id());
        } catch (Throwable $e) {
            foreach ($stored as $kind => $name) {
                $uploads->delete('generator/'.$kind, $name);
            }
            Cache::forget('generator-bill-saved:'.$this->getId());
            if ($e instanceof GeneratorRefused) {
                $this->addError('billNumber', $e->getMessage());

                return null;
            }
            if ($e instanceof RecordNotFoundException) {
                abort(404);
            }

            throw $e;
        }
        foreach ($bills->replaced() as [$folder, $name]) {
            $uploads->delete($folder, $name);
        }

        return redirect()->route('generators.bills.index')->with('toast', ['message' => $this->billId === null ? 'Bill added. It waits for the inspector.' : 'Bill saved.', 'tone' => 'success']);
    }

    /**
     * The lines to save; a line with the same material, quantity and amount as one loaded keeps that line's rate (it was
     * worked out from the quantity typed then, and only the rounded quantity is stored), each loaded line used once.
     *
     * @return list<array<string, mixed>>
     */
    private function linesWithKeptRates(): array
    {
        $unused = $this->original;

        return array_map(function ($l) use (&$unused) {
            $line = ['material_id' => $l['materialId'], 'quantity' => $l['quantity'], 'amount' => $l['amount'], 'remarks' => (string) ($l['remarks'] ?? '')];
            foreach ($unused as $i => $o) {
                if ($o['materialId'] === (int) $l['materialId'] && (float) $o['quantity'] === (float) $l['quantity'] && (float) $o['amount'] === (float) $l['amount']) {
                    unset($unused[$i]);

                    return $line + ['keep_rate' => $o['rate']];
                }
            }

            return $line;
        }, $this->lines);
    }

    public function render(GeneratorQuery $query)
    {
        $c = $this->choices($query);
        $generator = $this->generatorId && isset($c['generators'][$this->generatorId]) ? $query->findGenerator($this->generatorId, GeneratorAccess::academies()) : null;
        $last = $generator ? DB::table('generator_bill')->where('generator_id', $generator->id)->where('status', 1)->where('meter_reading', '>', 0)
            ->when($this->billId !== null, fn ($q) => $q->where('id', '!=', $this->billId))->orderByDesc('bill_date')->orderByDesc('id')->first(['bill_number', 'bill_date', 'meter_reading']) : null;

        return view('livewire.generators.bill-form', $c + [
            'generator' => $generator ? $query->describeGenerators([$generator])[(int) $generator->id] : null,
            'lastReading' => $last,
            'total' => array_sum(array_map(fn ($l) => is_array($l) && is_numeric($l['amount'] ?? null) ? (float) $l['amount'] : 0.0, $this->lines)),
        ])->title($this->billId ? 'Edit generator bill' : 'Add generator bill');
    }
}
