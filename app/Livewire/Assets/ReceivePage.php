<?php

namespace App\Livewire\Assets;

use App\Queries\Assets\AssetQuery;
use App\Rules\StorableText;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Services\Assets\Stock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Receive stock (CI3 Inventory::receive_asset + save_receive_asset) with receive_asset: one of the user's academies, a
 * date and up to 50 lines (asset, quantity, cost, remarks); each adds to the academy's row for that asset or creates it.
 */
#[Layout('layouts.app')]
#[Title('Receive stock')]
class ReceivePage extends Component
{
    use ReauthorizesOnUpdate;

    public const MAX_LINES = 50;

    public const SAVE_LIMIT = 30;

    public ?int $academyId = null;

    public string $date = '';

    /** @var list<array{typeId: ?int, assetId: ?int, quantity: string, cost: string, remarks: string}> */
    public array $lines = [];

    /** On every request (S14). */
    protected function authorizeAccess(): void
    {
        AssetAccess::authorize('receive_asset');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
        $this->date = now()->toDateString();
        $this->addLine();
    }

    public function addLine(): void
    {
        if (count($this->lines) < self::MAX_LINES) {
            $this->lines[] = ['typeId' => null, 'assetId' => null, 'quantity' => '', 'cost' => '', 'remarks' => ''];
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

    public function updated(string $property): void
    {
        if (preg_match('/^lines\.(\d+)\.typeId$/', $property, $m) === 1) {
            $this->lines[(int) $m[1]]['assetId'] = null;
        }
    }

    protected function rules(): array
    {
        $query = app(AssetQuery::class);
        $types = array_keys($query->typeChoices());
        $rules = [
            'academyId' => ['required', 'integer', Rule::in(array_keys($query->academyChoices(AssetAccess::academies())))],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'lines' => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            'lines.*' => ['array'],
        ];
        if (count($this->lines) > self::MAX_LINES) {
            return $rules; // M8: refused by the line limit before any line is looked up
        }
        foreach ($this->lines as $i => $line) {
            if (! is_array($line)) {
                continue; // refused by lines.*
            }
            $line += ['typeId' => null];
            $rules["lines.$i.typeId"] = ['required', 'integer', Rule::in($types)];
            $rules["lines.$i.assetId"] = ['required', 'integer', Rule::in(array_keys($line['typeId'] ? $query->assetChoices((int) $line['typeId']) : []))];
            $rules["lines.$i.quantity"] = ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'numeric', 'gt:0', 'max:'.\App\Services\Assets\StockImport::MAX_QUANTITY];
            $rules["lines.$i.cost"] = ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'numeric', 'max:'.\App\Services\Assets\StockImport::MAX_QUANTITY];
            $rules["lines.$i.remarks"] = ['nullable', 'string', 'max:111', new StorableText];
        }

        return $rules;
    }

    protected function messages(): array
    {
        return ['academyId.in' => 'Choose one of your academies.', 'lines.*.quantity.regex' => 'A number above zero.', 'lines.*.quantity.not_in' => 'A number above zero.',
            'lines.*.cost.regex' => 'A number.', 'lines.*.assetId.in' => 'Choose an asset of this type.', 'lines.*.typeId.required' => 'Choose a type.',
            'lines.*.assetId.required' => 'Choose an asset.'];
    }

    protected function validationAttributes(): array
    {
        return ['academyId' => 'academy'];
    }

    public function save(Stock $stock)
    {
        AssetAccess::authorize('receive_asset');
        $this->validate();
        $lines = array_map(fn (array $l) => $l + ['remarks' => ''], $this->lines); // validated: every line an array with its fields
        if (RateLimiter::hit('asset-receive:'.auth()->id(), 600) > self::SAVE_LIMIT) {
            $this->addError('academyId', 'Too many receipts in a short time; wait a few minutes.');

            return null;
        }
        if (! Cache::add('asset-receive-saved:'.$this->getId(), true, 300)) {
            return redirect()->route('assets.index'); // Save pressed twice: one receipt
        }
        try {
            $stock->receive($this->academyId, $this->date, array_map(fn ($l) => ['asset_type_id' => $l['typeId'], 'asset_id' => $l['assetId'],
                'quantity' => $l['quantity'], 'cost' => $l['cost'], 'remarks' => (string) $l['remarks']], $lines), (int) auth()->id());
        } catch (\Throwable $e) {
            Cache::forget('asset-receive-saved:'.$this->getId()); // nothing saved: Save works again

            throw $e;
        }

        return redirect()->route('assets.index', ['academy' => $this->academyId])
            ->with('toast', ['message' => count($this->lines).' '.(count($this->lines) === 1 ? 'asset' : 'assets').' received.', 'tone' => 'success']);
    }

    public function render(AssetQuery $query)
    {
        $types = $query->typeChoices();

        return view('livewire.assets.receive-page', [
            'academies' => $query->academyChoices(AssetAccess::academies()),
            'types' => $types,
            'assets' => collect($this->lines)->map(fn ($l) => is_array($l) && ! empty($l['typeId']) && isset($types[$l['typeId']]) ? $query->assetChoices((int) $l['typeId']) : [])->all(),
        ]);
    }
}
