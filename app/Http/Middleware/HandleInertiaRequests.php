<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): string|null
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'auth' => [
                // Whitelist what reaches the browser: every shared prop is
                // embedded in the HTML of every page.
                'user' => $request->user()?->only([
                    'id',
                    'name',
                    'username',
                    'email',
                    'email_verified_at',
                ]),
            ],
            'locale' => str(config('app.locale'))->replace('_', '-'),
            // Feature flags the pages need to show or hide links
            'features' => [
                'pricing' => (bool) config('plans.pricing_page'),
            ],
            'ziggy' => function () use ($request) {
                return array_merge((new Ziggy)->toArray(), [
                    'location' => $request->url(),
                ]);
            },
        ]);
    }
}
