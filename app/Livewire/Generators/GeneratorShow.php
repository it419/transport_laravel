<?php

namespace App\Livewire\Generators;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Generators\GeneratorQuery;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** A generator's page (CI3 view_generator + GN4): details, documents, its bills, spend this financial year and meter readings. */
#[Layout('layouts.app')]
class GeneratorShow extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public int $generatorId;

    protected function authorizeAccess(): void
    {
        GeneratorAccess::authorize('view_generator');
        app(GeneratorQuery::class)->findGenerator($this->generatorId, GeneratorAccess::academies()) ?? abort(404);
    }

    public function mount(int $generator): void
    {
        $this->generatorId = $generator;
        $this->authorizeAccess();
    }

    public function render(GeneratorQuery $query)
    {
        $g = $query->findGenerator($this->generatorId, GeneratorAccess::academies()) ?? abort(404);
        $figures = $query->generatorFigures($this->generatorId, GeneratorAccess::academies());
        $bills = DB::table('generator_bill')->whereIn('id', $figures['bills'])->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get();
        $fyStart = now()->month >= 4 ? now()->year : now()->year - 1;

        return view('livewire.generators.generator-show', [
            'g' => $g,
            'about' => $query->describeGenerators([$g])[(int) $g->id],
            'bills' => $bills,
            'billAbout' => $query->describeBills($bills),
            'billCount' => count($figures['bills']),
            'spend' => $figures['spend'],
            'year' => $fyStart.'–'.substr((string) ($fyStart + 1), 2),
            'readings' => $figures['readings'],
            'canSeeBills' => GeneratorAccess::allows('view_generator_bill'),
            'canListBills' => GeneratorAccess::allows('generator_bills'),
            'canEdit' => GeneratorAccess::allows('edit_generator'),
            'canAddBill' => GeneratorAccess::allows('add_generator_bill'),
        ])->title('Generator '.$g->engine_no);
    }
}
