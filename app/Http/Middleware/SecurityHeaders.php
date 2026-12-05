<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Before the page is rendered: @vite, @routes and Inertia's
        // progress bar put it on their tags
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'same-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        // Laravel's debug page is all inline: only while debugging, only errors
        if (! (config('app.debug') && $response->getStatusCode() >= 500)) {
            $headers->set('Content-Security-Policy', $this->contentSecurityPolicy($nonce));
        }

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Pages of a signed in user hold financial data, keep them out of
        // browser and proxy caches (shared computers, back button after logout).
        if ($request->user()) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    /**
     * Everything comes from this origin. Inline scripts (Ziggy's routes) and
     * styles (Inertia's progress bar) carry the nonce; Vue sets styles
     * through the DOM, which CSP doesn't block. The 2FA QR is an inline SVG
     * without style attributes, passkeys only talk to this origin.
     */
    private function contentSecurityPolicy(string $nonce): string
    {
        $self = "'self'";

        // Vite's dev server: its scripts, the styles it injects and HMR
        if (app()->isLocal() && is_file(Vite::hotFile())) {
            $vite = rtrim((string) file_get_contents(Vite::hotFile()));
            $self .= " {$vite}";
            $hmr = preg_replace('#^http#', 'ws', $vite);
        }

        $directives = [
            'default-src' => "'self'",
            'script-src' => "{$self} 'nonce-{$nonce}'",
            'style-src' => "{$self} 'nonce-{$nonce}'",
            'img-src' => "{$self} data:",
            'font-src' => $self,
            'connect-src' => isset($hmr) ? "{$self} {$hmr}" : "'self'",
            'frame-ancestors' => "'none'",
            'base-uri' => "'self'",
            'form-action' => "'self'",
            'object-src' => "'none'",
        ];

        return collect($directives)
            ->map(fn (string $value, string $directive) => "{$directive} {$value}")
            ->implode('; ');
    }
}
