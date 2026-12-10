<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_guest_can_open_the_login_form(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }
}
