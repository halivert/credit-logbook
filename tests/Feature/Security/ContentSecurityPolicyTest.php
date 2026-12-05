<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite as ViteInstance;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ContentSecurityPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_scripts_need_the_nonce_of_the_page(): void
    {
        $response = $this->get(route('login'))->assertOk();
        $nonce = $this->nonce($response);

        $policy = $response->headers->get('Content-Security-Policy');

        foreach ([
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' 'nonce-{$nonce}'",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ] as $directive) {
            $this->assertStringContainsString($directive, $policy);
        }

        $this->assertStringNotContainsString('unsafe-inline', $policy);
    }

    public function test_every_script_on_the_page_carries_the_nonce(): void
    {
        $response = $this->get(route('login'));
        $nonce = $this->nonce($response);

        preg_match_all('/<script\b[^>]*>/', $response->getContent(), $scripts);

        // Ziggy's routes at least
        $executable = array_filter($scripts[0], fn (string $tag) => ! str_contains($tag, 'application/json'));
        $this->assertNotEmpty($executable);

        foreach ($executable as $tag) {
            $this->assertStringContainsString("nonce=\"{$nonce}\"", $tag);
        }

        // For what Inertia and Vite add at runtime
        $response->assertSee("<meta property=\"csp-nonce\" nonce=\"{$nonce}\">", false);
    }

    public function test_each_response_gets_its_own_nonce(): void
    {
        $first = $this->nonce($this->get(route('login')));
        $second = $this->nonce($this->get(route('login')));

        $this->assertNotSame($first, $second);
    }

    public function test_signed_in_pages_have_it_too(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('credit-cards.index'));

        $this->assertStringContainsString("'nonce-{$this->nonce($response)}'", $response->headers->get('Content-Security-Policy'));
    }

    public function test_the_vite_dev_server_is_allowed_only_locally(): void
    {
        // Not public/hot, which belongs to Sail's dev server, and another
        // address: passing can't depend on it. withoutVite's fake ignores
        // useHotFile, so a real Vite.
        $hot = tempnam(sys_get_temp_dir(), 'hot');
        File::put($hot, 'http://vite.test:5173');
        Vite::swap((new ViteInstance)->useHotFile($hot));

        // With a hot file Inertia renders through the dev server (SSR), which
        // isn't there
        config(['inertia.ssr.enabled' => false]);

        try {
            $policy = $this->get(route('login'))->headers->get('Content-Security-Policy');
            $this->assertStringNotContainsString('vite.test', $policy);

            $this->app['env'] = 'local';
            $policy = $this->get(route('login'))->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("script-src 'self' http://vite.test:5173", $policy);
            $this->assertStringContainsString('ws://vite.test:5173', $policy);
        } finally {
            File::delete($hot);
        }
    }

    private function nonce(TestResponse $response): string
    {
        preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $match);
        $this->assertNotEmpty($match, 'The policy has no nonce');

        return $match[1];
    }
}
