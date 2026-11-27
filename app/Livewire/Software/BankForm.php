<?php

namespace App\Livewire\Software;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Rules\StorableText;
use App\Services\Software\BankCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Add a bank (CI3 add_bank + save_bank) or edit one (update_bank). */
#[Layout('layouts.app')]
class BankForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public ?int $id = null;

    public string $name = '';

    public string $alias = '';

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', $this->id === null ? 'add_bank' : 'update_bank');
    }

    public function mount(?int $id = null): void
    {
        $this->id = $id;
        $this->authorizeAccess();
        if ($id !== null) {
            $row = DB::table('banks')->where('id', $id)->first() ?? abort(404);
            $this->id = $id;
            $this->name = (string) $row->bank_name;
            $this->alias = (string) $row->bank_alias_name;
        }
    }

    public function save(BankCatalog $banks)
    {
        Gate::authorize('menu', $this->id === null ? 'add_bank' : 'update_bank');
        $this->validate([
            'name' => ['required', 'string', 'max:255', new StorableText],
            'alias' => ['required', 'string', 'max:255', new StorableText],
        ], [], ['alias' => 'alias name']);

        if ($banks->nameTaken($this->name, $this->id)) {
            $this->addError('name', 'A bank with this name already exists.');

            return null;
        }

        $this->id === null ? $banks->create($this->name, $this->alias) : $banks->update($this->id, $this->name, $this->alias);

        return redirect()->route('software.banks.index')
            ->with('toast', ['message' => $this->id === null ? 'Bank saved successfully' : 'Bank updated successfully', 'tone' => 'success']);
    }

    public function render()
    {
        $similar = trim($this->name) === '' ? collect() : DB::table('banks')
            ->where('bank_name', 'like', \App\Queries\Software\SoftwareQuery::like($this->name))
            ->when($this->id !== null, fn ($q) => $q->where('id', '<>', $this->id))
            ->orderBy('bank_name')->limit(8)->pluck('bank_name');

        return view('livewire.software.bank-form', ['similar' => $similar, 'total' => DB::table('banks')->count()])
            ->title($this->id ? 'Edit bank' : 'Add bank');
    }
}
