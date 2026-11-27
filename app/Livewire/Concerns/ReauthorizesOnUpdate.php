<?php

namespace App\Livewire\Concerns;

/**
 * Runs a page's access check on every request of the component (clicks, filters, paging, polling), not only when the
 * page opens: a permission taken away, or a record moved out of the person's academies, then stops an open tab at its
 * next request instead of at the next reload (security review S14).
 *
 * The component puts its check in authorizeAccess() and calls it from mount() too.
 */
trait ReauthorizesOnUpdate
{
    /** The page's access check: its permission and, where the page has one, the record's scope. */
    abstract protected function authorizeAccess(): void;

    /** Livewire calls hydrate + trait name on every request after the first. */
    public function hydrateReauthorizesOnUpdate(): void
    {
        $this->authorizeAccess();
    }
}
