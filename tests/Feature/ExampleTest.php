<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_returns_a_successful_response(): void
    {
        $this->get('/')->assertStatus(200);
    }

    public function test_results_page_returns_a_successful_response(): void
    {
        $this->get('/results')->assertStatus(200);
    }
}
