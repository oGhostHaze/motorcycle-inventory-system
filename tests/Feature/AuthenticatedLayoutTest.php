<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticatedLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_header_links_to_dashboard_and_uses_business_name(): void
    {
        config(['app.name' => 'Farmview Motorparts']);
        $this->actingAs(User::factory()->create());
        $response = $this->get(route('profile.show'));
        $response->assertOk()
            ->assertSee('aria-label="Farmview Motorparts dashboard"', false)
            ->assertSee('href="' . route('dashboard') . '" class="app-brand"', false)
            ->assertSee('farmview-name')
            ->assertSee(asset('sprocket.svg'), false)
            ->assertSee('Mobile navigation');
    }
}
