<?php

namespace Tests\Feature;

use App\Models\TrainingResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_returns_a_successful_response(): void
    {
        $this->get('/')->assertStatus(200);
    }

    public function test_xception_page_shows_formulas_with_and_without_training(): void
    {
        $this->get('/xception')->assertOk()->assertSee('Rumus model');

        TrainingResult::create(['split_ratio' => 80, 'auc_roc' => 0.9, 'confusion_matrix' => [[8, 2], [1, 9]]]);

        // accuracy = (9 + 8) / 20
        $this->get('/xception')->assertOk()->assertSee('0{,}8500');
        $this->get('/')->assertOk()->assertSee('Kesalahan model per rasio');
    }

    public function test_results_page_returns_a_successful_response(): void
    {
        $this->get('/results')->assertStatus(200);
    }
}
