<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Menyiapkan lingkungan pengujian dan menonaktifkan mocking output konsol
     * apabila pustaka Mockery tidak terpasang.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (! class_exists(\Mockery::class)) {
            $this->mockConsoleOutput = false;
        }

        parent::setUp();
    }
}
