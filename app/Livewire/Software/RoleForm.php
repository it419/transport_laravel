<?php

namespace App\Livewire\Software;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Rules\StorableText;
use App\Services\Software\RoleCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Add a role (CI3 add_role + save_role) or rename one (update_role). The slug is set on create and fixed afterwards. */
#[Layout('layouts.app')]
class RoleForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public ?int $id = null;

    public string $name = '';

    public string $slug = '';

    /** Once the slug is typed by hand, the name no longer rewrites it. */
    public bool $slugTouched = false;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', $this->id === null ? 'add_role' : 'update_role');
    }

    public function mount(?int $id = null): void
    {
        $this->id = $id;
        $this->authorizeAccess();
        if ($id !== null) {
            $row = DB::table('roles')->where('id', $id)->first() ?? abort(404);
            $this->id = $id;
            $this->name = (string) $row->role_name;
            $this->slug = (string) $row->slug;
        }
    }

    public function updatedName(): void
    {
        if ($this->id === null && ! $this->slugTouched) {
            $this->slug = Str::slug($this->name, '_');
        }
    }

    public function updatedSlug(): void
    {
        $this->slugTouched = true;
    }

    public function save(RoleCatalog $roles)
    {
        Gate::authorize('menu', $this->id === null ? 'add_role' : 'update_role');
        $rules = ['name' => ['required', 'string', 'max:100', new StorableText]];
        if ($this->id === null) {
            $rules['slug'] = ['required', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/'];
        }
        $this->validate($rules, ['slug.regex' => 'Use lower-case letters, digits and _ only.']);

        if ($roles->nameTaken($this->name, $this->id)) {
            $this->addError('name', 'A role with this name already exists.');

            return null;
        }
        if ($this->id === null && $roles->slugTaken($this->slug)) {
            $this->addError('slug', 'Another role already uses this slug.');

            return null;
        }

        $this->id === null ? $roles->create($this->name, $this->slug) : $roles->rename($this->id, $this->name);

        return redirect()->route('software.roles.index')
            ->with('toast', ['message' => $this->id === null ? 'Role saved successfully' : 'Role updated successfully', 'tone' => 'success']);
    }

    public function render()
    {
        $staff = $this->id !== null ? DB::table('staff')->where('role_id', $this->id)->where('status', 1)->count() : null;

        return view('livewire.software.role-form', ['staffCount' => $staff])
            ->title($this->id ? 'Edit role' : 'Add role');
    }
}
