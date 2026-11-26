<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireAccessPassword;
use App\Models\Board;
use App\Models\Participant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.access_password' => 'tajne-retro']);
    }

    public function test_without_the_password_every_page_leads_to_the_password_screen(): void
    {
        $board = Board::factory()->create();

        $this->get(route('join'))->assertRedirect(route('access'));
        $this->actingAs(Participant::factory()->create())->get(route('boards.show', $board))->assertRedirect(route('access'));
    }

    public function test_a_wrong_password_is_rejected(): void
    {
        $this->post(route('access.store'), ['password' => 'zgaduje'])
            ->assertSessionHasErrors('password')
            ->assertCookieMissing(RequireAccessPassword::COOKIE);
    }

    public function test_the_right_password_lets_the_browser_in(): void
    {
        $this->post(route('access.store'), ['password' => 'tajne-retro'])
            ->assertCookie(RequireAccessPassword::COOKIE, RequireAccessPassword::fingerprint());

        $this->withCookie(RequireAccessPassword::COOKIE, RequireAccessPassword::fingerprint())
            ->get(route('join'))
            ->assertOk();
    }

    public function test_changing_the_password_locks_everyone_out_again(): void
    {
        $oldFingerprint = RequireAccessPassword::fingerprint();
        config(['app.access_password' => 'nowe-haslo']);

        $this->withCookie(RequireAccessPassword::COOKIE, $oldFingerprint)
            ->get(route('join'))
            ->assertRedirect(route('access'));
    }

    public function test_without_a_configured_password_the_app_is_open(): void
    {
        config(['app.access_password' => null]);

        $this->get(route('join'))->assertOk();
    }

    public function test_the_health_check_stays_reachable(): void
    {
        $this->get('/up')->assertOk();
    }
}
