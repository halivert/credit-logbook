<?php

namespace App\Exceptions;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->renderable(function (NotFoundHttpException $e, Request $request) {
            if ($request->wantsJson()) {
                return response()->json(
                    [
                        'message' => __('No encontrado'),
                    ],
                    Response::HTTP_NOT_FOUND
                );
            }
        });
    }

    /**
     * Errors people can run into get a page in the app's look, with a way
     * back. Server errors keep Laravel's page while debugging.
     */
    public function render($request, Throwable $e): SymfonyResponse
    {
        $response = parent::render($request, $e);
        $status = $response->getStatusCode();

        if (
            $request->expectsJson()
            || ! in_array($status, [403, 404, 419, 429, 500, 503])
            || ($status >= 500 && config('app.debug'))
        ) {
            return $response;
        }

        // An error can come before HandleInertiaRequests runs (a missing
        // model in the URL): share its props too, for who is signed in.
        // Without a session (a URL matching no route) there's nothing to share.
        if ($request->hasSession()) {
            Inertia::share(app(HandleInertiaRequests::class)->share($request));
        }

        return Inertia::render('Error', [
            'status' => $status,
            'message' => $this->publicMessage($e, $status),
        ])
            ->toResponse($request)
            ->setStatusCode($status);
    }

    /**
     * Only refusals written for people (like a plan's limit), never what a
     * server error says.
     */
    private function publicMessage(Throwable $e, int $status): ?string
    {
        if ($status !== 403 || ! ($e instanceof AuthorizationException || $e instanceof HttpExceptionInterface)) {
            return null;
        }

        $message = $e->getMessage();

        return $message && $message !== 'This action is unauthorized.' ? $message : null;
    }
}
