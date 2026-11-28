<?php

namespace App\Livewire\Driver;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Driver\DriverQuery;
use App\Services\Driver\DriverRefused;
use App\Services\Driver\RecordFixes;
use App\Support\RecordChanges;
use Illuminate\Database\RecordNotFoundException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * DR3, admins only (CI3 Driver::update_transaction_status + update_hp_status / update_excel_status, an unlinked page
 * that checked nothing): the fuel card transactions (HP or the imported sheet) by vehicle number, paginated; each one
 * switched between settled (1) and not (NULL), CI3's toggle, recorded in lv_record_changes.
 */
#[Layout('layouts.app')]
#[Title('Settle fuel transactions')]
class SettleTransactions extends Component
{
    use ReauthorizesOnUpdate;
    use WithPagination;

    public const SOURCES = ['hp_transactions' => 'HP card transactions', 'transaction_excel' => 'Imported transactions'];

    #[Url]
    public string $source = 'hp_transactions';

    #[Url(as: 'q')]
    public string $search = '';

    protected function authorizeAccess(): void
    {
        DriverAccess::authorize('driver');
        abort_unless(DriverAccess::isAdmin(), 403);
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function toggle(RecordFixes $fixes, string $table, int $id, bool $settled): void
    {
        abort_unless(isset(self::SOURCES[$table]), 404);
        try {
            $now = $fixes->setSettled($table, $id, $settled, (int) auth()->id());
        } catch (DriverRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->dispatch('toast', message: 'Transaction '.$id.' marked '.($now === '1' ? 'settled' : 'not settled').'.', tone: 'success');
    }

    public function render(DriverQuery $query)
    {
        $source = isset(self::SOURCES[$this->source]) ? $this->source : 'hp_transactions';

        return view('livewire.driver.settle-transactions', [
            'table' => $source,
            'rows' => $query->transactions($source, $this->search)->paginate(DriverQuery::PER_PAGE),
            'fixes' => RecordChanges::latest(RecordFixes::TRANSACTIONS, RecordChanges::FIX),
        ]);
    }
}
