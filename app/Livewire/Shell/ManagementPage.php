<?php

namespace App\Livewire\Shell;

use App\Shell\Launcher;
use App\Shell\ManagementFigures;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One management's pages as blocks (spec §3). Unknown or not visible to the user: 404, as if it did not exist. */
#[Layout('layouts.app')]
class ManagementPage extends Component
{
    #[Locked]
    public string $key = '';

    public function mount(Launcher $launcher, string $management): void
    {
        $launcher->management(auth()->user(), $management) ?? abort(404);
        $this->key = $management;
    }

    public function render(Launcher $launcher, ManagementFigures $figures)
    {
        /** @var \App\Models\Staff $user */
        $user = auth()->user();
        $management = $launcher->management($user, $this->key) ?? abort(404);

        return view('livewire.shell.management-page', [
            'management' => $management,
            'figure' => $figures->forAll($user, $launcher->areas($user))[$this->key] ?? null,
        ])->title($management['label']);
    }
}
