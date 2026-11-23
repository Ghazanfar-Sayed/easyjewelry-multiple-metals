<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests act as the seeded admin, who has no two-factor set up: without this every page
        // would redirect to the setup page (EnsureTwoFactorSetUp). TwoFactorTest switches it on.
        config(['legacy.two_factor.enabled' => false]);
    }
}
