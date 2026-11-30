<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_missing_page_has_the_apps_look(): void
    {
        $this->get('/no-existe')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Error')
                ->where('status', 404)
                ->where('message', null));
    }

    #[Test]
    public function a_refusal_written_for_people_is_shown(): void
    {
        Route::get('/test-refusal', fn () => throw new \Illuminate\Auth\Access\AuthorizationException('Tu plan incluye 2 tarjetas.'))
            ->middleware('web');

        $this->get('/test-refusal')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->where('status', 403)
                ->where('message', 'Tu plan incluye 2 tarjetas.'));

        Route::get('/test-default-refusal', fn () => abort(403))->middleware('web');

        $this->get('/test-default-refusal')
            ->assertInertia(fn (Assert $page) => $page->where('message', null));
    }

    #[Test]
    public function server_errors_never_show_what_went_wrong(): void
    {
        config(['app.debug' => false]);
        Route::get('/test-error', fn () => throw new RuntimeException('secret detail'))->middleware('web');

        $this->get('/test-error')
            ->assertStatus(500)
            ->assertDontSee('secret detail')
            ->assertInertia(fn (Assert $page) => $page
                ->where('status', 500)
                ->where('message', null));
    }

    #[Test]
    public function the_api_keeps_answering_json(): void
    {
        $this->getJson('/no-existe')
            ->assertNotFound()
            ->assertJson(['message' => 'No encontrado']);
    }

    #[Test]
    public function signed_in_it_knows_who_is_there_to_go_back_to_the_cards(): void
    {
        // A card that doesn't exist: the route matches, the session started
        $this->actingAs(User::factory()->create())
            ->get(route('credit-cards.show', '00000000-0000-0000-0000-000000000000'))
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Error')
                ->whereNot('auth.user', null));
    }
}
