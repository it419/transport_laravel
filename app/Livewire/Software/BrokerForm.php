<?php

namespace App\Livewire\Software;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Rules\StorableText;
use App\Services\Software\BrokerCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Add a broker (CI3 add_broker + save_broker) or edit an active one (update_broker). */
#[Layout('layouts.app')]
class BrokerForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public ?int $id = null;

    public string $name = '';

    public string $mobile = '';

    public string $email = '';

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', $this->id === null ? 'add_broker' : 'update_broker');
    }

    public function mount(?int $id = null): void
    {
        $this->id = $id;
        $this->authorizeAccess();
        if ($id !== null) {
            $row = DB::table('brokers')->where('broker_id', $id)->where('status', 1)->first() ?? abort(404);
            $this->id = $id;
            $this->name = (string) $row->name;
            $this->email = trim((string) $row->email);
            $real = DB::table(BrokerCatalog::PHONES)->where('broker_id', $id)->value('mobile');
            $this->mobile = (string) BrokerCatalog::displayMobile($real, $row->mobile_number);
        }
    }

    public function save(BrokerCatalog $brokers)
    {
        Gate::authorize('menu', $this->id === null ? 'add_broker' : 'update_broker');
        $this->mobile = preg_replace('/[\s-]+/', '', $this->mobile) ?? '';
        $this->validate([
            'name' => ['required', 'string', 'max:111', new StorableText],
            'mobile' => ['required', 'regex:/^\d{10}$/'],
            'email' => ['required', 'email', 'max:111'],
        ], ['mobile.regex' => 'Enter the 10-digit mobile number.'], ['mobile' => 'mobile number']);

        if ($brokers->mobileTaken($this->mobile, $this->id)) {
            $this->addError('mobile', 'Another broker already has this mobile number.');

            return null;
        }

        $this->id === null
            ? $brokers->create($this->name, $this->mobile, $this->email, (int) auth()->id())
            : $brokers->update($this->id, $this->name, $this->mobile, $this->email);

        return redirect()->route('software.brokers.index')
            ->with('toast', ['message' => $this->id === null ? 'Broker saved successfully' : 'Broker updated successfully', 'tone' => 'success']);
    }

    public function render()
    {
        return view('livewire.software.broker-form', [
            'lost' => $this->id !== null && $this->mobile === '',
            'activeCount' => DB::table('brokers')->where('status', 1)->count(),
        ])->title($this->id ? 'Edit broker' : 'Add broker');
    }
}
