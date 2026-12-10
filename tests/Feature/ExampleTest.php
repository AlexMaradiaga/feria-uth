<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_open_login(): void
    {
        $this->withoutVite()->get('/ingresar')->assertOk()->assertHeader('X-Frame-Options', 'DENY');
    }
}
