<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // the tests do not need the built javascript
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }
}
