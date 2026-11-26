<?php

namespace App\Livewire\Notification;

/**
 * The WhatsApp message, WhatsApp attachment and bulk message pages: CI3 lists them only in its hand-written admin menu
 * and checks no permission at all (anyone signed in could send by URL). Laravel lets admins in only.
 */
trait AdminOnly
{
    protected function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->legacyRole() === 'admin', 403);
    }
}
