<?php

use App\Http\Middleware\ForceJsonResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',                 // every route in routes/api.php starts with /api/v1
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Prepend (not append) so it runs before auth:sanctum.
        // Laravel moves auth ahead of SubstituteBindings; prepending keeps ForceJsonResponse first.
        $middleware->api(prepend: [
            ForceJsonResponse::class,
        ]);

        // API guests get a 401 JSON, never a redirect to a login page.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : '/',
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // One rule for every error on an API path, so they all share one shape:
        // { "message": "...", "code": "...", "errors": { ... } }   ("errors" only for 422)
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null; // web routes keep Laravel's normal error pages
            }

            if ($e instanceof HttpResponseException) {
                return null; // already carries its own response
            }

            $debug = (bool) config('app.debug');

            [$status, $code, $message] = match (true) {
                $e instanceof ValidationException => [
                    422, 'VALIDATION_ERROR', $e->getMessage(),
                ],
                $e instanceof AuthenticationException => [
                    401, 'UNAUTHENTICATED', 'Unauthenticated.',
                ],
                // Laravel turns AuthorizationException into AccessDeniedHttpException before this runs.
                $e instanceof AccessDeniedHttpException => [
                    403, 'FORBIDDEN', $e->getMessage() ?: 'This action is unauthorized.',
                ],
                // Covers unknown routes and ModelNotFoundException (Laravel converts it first).
                $e instanceof NotFoundHttpException => [
                    404, 'NOT_FOUND', 'Resource not found.',
                ],
                $e instanceof MethodNotAllowedHttpException => [
                    405, 'METHOD_NOT_ALLOWED', 'This method is not allowed for this route.',
                ],
                $e instanceof ThrottleRequestsException => [
                    429, 'TOO_MANY_REQUESTS', 'Too many requests. Please try again later.',
                ],
                // Any other HTTP error, e.g. abort(409) or abort(419).
                $e instanceof HttpExceptionInterface => [
                    $e->getStatusCode(), 'HTTP_ERROR', $e->getMessage() ?: 'Request failed.',
                ],
                default => [
                    500, 'SERVER_ERROR', $debug ? $e->getMessage() : 'Something went wrong.',
                ],
            };

            $body = [
                'message' => $message,
                'code' => $code,
            ];

            if ($e instanceof ValidationException) {
                $body['errors'] = $e->errors();
            }

            // Extra detail only on a developer's machine (APP_DEBUG=true), never in front of users.
            if ($debug && $status >= 500) {
                $body['debug'] = [
                    'exception' => $e::class,
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ];
            }

            // Keeps headers such as Allow (405) and Retry-After (429).
            $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

            return response()->json($body, $status, $headers);
        });
    })->create();
