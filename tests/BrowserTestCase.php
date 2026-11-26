<?php

namespace Tests;

/** Browser tests load the real built assets (npm run build), so Alpine, Livewire and the CSS run as in use. */
abstract class BrowserTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withVite();
    }
}
