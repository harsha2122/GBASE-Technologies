<?php

namespace Tests\Feature;

use App\Models\Page;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_application_returns_a_successful_response(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        Page::create(['slug' => 'home', 'title' => 'Home']);

        $this->get('/')->assertOk();
    }
}
