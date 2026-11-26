<?php

namespace App\Livewire\Notification;

use App\Queries\Notification\NotificationQuery;
use App\Rules\StorableText;
use App\Services\Notification\RoleMessages;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * WhatsApp text to a role (CI3 Notification::add_whatsappmessage + savewhatsappmessage). Admins only: CI3 shows the page
 * in its hand-written admin menu and checks nothing. Preview first (NT3): who gets it, who is left out; then send.
 */
#[Layout('layouts.app')]
#[Title('WhatsApp to a role')]
class RoleMessageForm extends Component
{
    use AdminOnly;

    /** Role messages one person may send in 10 minutes. */
    public const SEND_LIMIT = 10;

    public ?int $roleId = null;

    public string $description = '';

    /** Set only by preview() on the server: a browser cannot skip the preview (NT3). */
    #[Locked]
    public bool $previewed = false;

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    /** Any change after the preview means a new preview. */
    public function updated(string $name): void
    {
        if (in_array($name, ['roleId', 'description'], true)) {
            $this->previewed = false;
        }
    }

    protected function rules(): array
    {
        return [
            'roleId' => ['required', 'integer', Rule::in(array_keys(app(NotificationQuery::class)->roles()))],
            // whatsappmessage is utf8 (3 bytes): emoji would be saved as ???? (as in CI3)
            'description' => ['required', 'string', 'max:2000', new StorableText],
        ];
    }

    protected function messages(): array
    {
        return ['roleId.in' => 'Choose an active role.'];
    }

    protected function validationAttributes(): array
    {
        return ['roleId' => 'role', 'description' => 'message'];
    }

    public function preview(): void
    {
        $this->authorizeAdmin();
        $this->validate();
        $this->previewed = true;
    }

    public function send(RoleMessages $messages): void
    {
        $this->authorizeAdmin();
        if (! $this->previewed) {
            $this->addError('roleId', 'Press Preview first to see who will get it.');

            return;
        }
        $this->validate();
        if ($messages->recipients((int) $this->roleId)['to']->isEmpty()) {
            $this->addError('roleId', 'Nobody in this role has a usable mobile number; nothing was sent.');

            return;
        }
        // Counted before the work: parallel sends cannot all pass the check first.
        if (RateLimiter::hit('role-message:'.auth()->id(), 600) > self::SEND_LIMIT) {
            $this->addError('description', 'Too many role messages in a short time; wait a few minutes and send again.');

            return;
        }
        // Send pressed twice: one message per preview.
        if (! Cache::add('role-message-sent:'.$this->getId().':'.md5($this->roleId.'|'.$this->description), true, 120)) {
            return;
        }
        $count = $messages->send((int) $this->roleId, trim($this->description));
        if ($count < 0) {
            Cache::forget('role-message-sent:'.$this->getId().':'.md5($this->roleId.'|'.$this->description));
            $this->addError('description', 'WhatsApp did not accept the message; nothing was recorded. Try again in a moment.');

            return;
        }
        $this->reset('description', 'previewed');
        $this->dispatch('toast', message: 'Sent to '.$count.' '.($count === 1 ? 'number' : 'numbers').'.', tone: 'success');
    }

    public function render(NotificationQuery $query, RoleMessages $messages)
    {
        $this->authorizeAdmin();
        $roles = $query->roles();
        $role = $this->roleId !== null && isset($roles[$this->roleId]) ? $this->roleId : null;

        return view('livewire.notification.role-message-form', [
            'roles' => $roles,
            'roleName' => $role !== null ? $roles[$role] : null,
            'recipients' => $this->previewed && $role !== null ? $messages->recipients($role) : null,
            'recent' => $messages->recent(),
        ]);
    }
}
