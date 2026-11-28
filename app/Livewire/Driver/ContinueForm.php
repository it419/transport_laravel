<?php

namespace App\Livewire\Driver;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Driver\DriverQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Continue\ContinueRefused;
use App\Services\Continue\ContinueRequests;
use App\Support\LegacyUploads;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Continue a discontinued driver (CI3 continueprocess/form/driver + save; CN1): why and when he left, New (a free
 * vehicle of his academy) or Replace (an approved driver on a vehicle there), remarks and all six documents (the
 * photo JPG / PNG only). He is back at once, waiting for approval; the vehicle is assigned when he is approved. Who may
 * continue him: DriverAccess::canContinueDriver (CI3's continue_count rule); each continue counts.
 */
#[Layout('layouts.app')]
class ContinueForm extends Component
{
    use ReauthorizesOnUpdate;
    use WithFileUploads;

    #[Locked]
    public int $driverId;

    public string $mode = 'new';

    public ?int $target = null;

    public string $remarks = '';

    /** @var array<string, mixed> document column => upload */
    public array $documents = [];

    protected function authorizeAccess(): void
    {
        abort_unless(DriverAccess::canContinue(), 403);
        $row = app(DriverQuery::class)->find($this->driverId, DriverAccess::academies()) ?? abort(404);
        abort_unless(ContinueRequests::isDiscontinued($row), 404);
        // CI3's continue_count rule: office staff continue a driver once (staff 818 twice); checked on every request
        abort_unless(DriverAccess::canContinueDriver($row), 403);
    }

    public function mount(int $id): void
    {
        $this->driverId = $id;
        $this->authorizeAccess();
    }

    public function updatedMode(): void
    {
        $this->mode = $this->mode === 'replace' ? 'replace' : 'new';
        $this->target = null;
    }

    /** @return list<array<string, mixed>> */
    private function options(): array
    {
        $continue = app(ContinueRequests::class);

        return $continue->options('driver', $continue->record('driver', $this->driverId), $this->mode, DriverAccess::continueScope());
    }

    protected function rules(): array
    {
        $rules = [
            'mode' => ['required', 'in:new,replace'],
            'target' => ['required', 'integer'],
            'remarks' => ['required', 'string', 'max:1000', new StorableText],
        ];
        foreach (ContinueRequests::TYPES['driver']['documents'] as $column => [, , $imageOnly]) {
            $types = match (true) {
                in_array($column, ContinueRequests::TYPES['driver']['pdf_only'], true) => 'pdf', // C8: as the add form
                $imageOnly => 'jpg,jpeg,png',
                default => 'pdf,jpg,jpeg,png',
            };
            $rules['documents.'.$column] = ['required', 'file', 'max:'.LegacyUploads::MAX_KB, 'extensions:'.$types, new AllowedDocument];
        }

        return $rules;
    }

    protected function messages(): array
    {
        $pdf = collect(ContinueRequests::TYPES['driver']['pdf_only'])
            ->mapWithKeys(fn ($c) => ['documents.'.$c.'.extensions' => 'Upload the '.ContinueRequests::TYPES['driver']['documents'][$c][0].' document as a PDF.'])->all();

        return $pdf + ['target.required' => $this->mode === 'replace' ? 'Choose who is replaced.' : 'Choose the vehicle.', 'documents.*.required' => 'Every document is required.',
            'documents.any_other_driver_document.extensions' => 'The photo is a JPG or PNG.'];
    }

    public function save(ContinueRequests $continue, LegacyUploads $uploads)
    {
        $this->authorizeAccess();
        $this->validate();
        $guard = 'driver-continue:'.$this->getId();
        if (! Cache::add($guard, true, 300)) {
            return redirect()->route('driver.discontinued');
        }
        $docs = ContinueRequests::TYPES['driver']['documents'];
        $stored = [];
        try {
            foreach ($docs as $column => [, $folder]) {
                $stored[$column] = $uploads->store($this->documents[$column], $folder);
            }
            $continue->submit('driver', $continue->record('driver', $this->driverId), (int) auth()->id(), ['mode' => $this->mode, 'target' => $this->target],
                $this->remarks, $stored, DriverAccess::continueScope());
        } catch (Throwable $e) {
            foreach ($stored as $column => $name) {
                $uploads->delete($docs[$column][1], $name);
            }
            Cache::forget($guard);
            if ($e instanceof ContinueRefused) {
                $this->addError(str_contains($e->getMessage(), 'remarks') ? 'remarks' : 'target', $e->getMessage());

                return null;
            }

            throw $e;
        }

        return redirect()->route('driver.discontinued')->with('toast', ['message' => 'Driver continued and sent for approval. The vehicle is assigned when he is approved.', 'tone' => 'success']);
    }

    public function render(DriverQuery $query, ContinueRequests $continue)
    {
        $c = $query->find($this->driverId, DriverAccess::academies()) ?? abort(404);

        return view('livewire.driver.continue-form', [
            'c' => $c,
            'previous' => $continue->previous($c),
            'options' => $this->options(),
            'docs' => ContinueRequests::TYPES['driver']['documents'],
        ])->title('Continue '.$c->name);
    }
}
