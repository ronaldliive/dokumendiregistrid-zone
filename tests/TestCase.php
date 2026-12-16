<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        if (! in_array('external', $this->groups(), true)) {
            Http::preventStrayRequests();
            Storage::fake('r2');
            Storage::fake('r2_private');
        }
    }
}
