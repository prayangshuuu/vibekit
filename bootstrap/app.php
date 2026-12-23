<?php

use App\Http\Middleware\AttachRequestId;
use App\Http\Middleware\BlockDemoAdminUploads;
use App\Http\Middleware\CheckMaintenanceMode;
use App\Http\Middleware\EnforceImpersonationGuards;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ValidateJsonBody;
use App\Support\Api\ApiError;
use App\Support\Api\ApiException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $trustedProxies = env('TRUSTED_PROXIES');
        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $at = trim($trustedProxies) === '*'
                ? '*'
                : array_values(array_filter(array_map('trim', explode(',', $trustedProxies))));
            $middleware->trustProxies(at: $at);
        }

        $middleware->prepend(AttachRequestId::class);
        $middleware->append(ValidateJsonBody::class);
        $middleware->append(CheckMaintenanceMode::class);
        $middleware->statefulApi();
        // Before records are looked up, so a closed route answers the same for every id.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureModuleEnabled::class);

        $middleware->web(append: [
            EnforceImpersonationGuards::class,
            BlockDemoAdminUploads::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->api(append: [
            EnforceImpersonationGuards::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Sends nothing until SENTRY_LARAVEL_DSN is set.
        Integration::handles($exceptions);

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($e instanceof ApiException) {
                if ($request->is('api/v1/*') || $request->expectsJson()) {
                    return ApiError::response($request, $e->statusCode, $e->errorCode, $e->getMessage(), $e->details, $e->headers);
                }

                return response($e->getMessage(), $e->statusCode, $e->headers);
            }

            if (! $request->is('api/v1/*')) {
                return null;
            }

            if ($e instanceof ValidationException) {
                return ApiError::response($request, 422, 'validation_failed', 'Check the highlighted fields.', $e->errors());
            }

            if ($e instanceof AuthenticationException) {
                return ApiError::response($request, 401, 'unauthenticated', 'Authentication is required.');
            }

            if ($e instanceof AuthorizationException) {
                return ApiError::response($request, 403, 'forbidden', 'You do not have permission to perform this action.');
            }

            if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
                return ApiError::response($request, 404, 'not_found', 'The requested resource was not found.');
            }

            if ($e instanceof MethodNotAllowedHttpException) {
                return ApiError::response($request, 405, 'method_not_allowed', 'The HTTP method is not allowed for this route.');
            }

            if ($e instanceof ThrottleRequestsException) {
                return ApiError::response($request, 429, 'rate_limited', 'Too many requests. Please try again later.', [], $e->getHeaders());
            }

            if ($e instanceof TokenMismatchException) {
                return ApiError::response($request, 419, 'csrf_mismatch', 'Your session has expired. Refresh and try again.');
            }

            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();
                $code = match ($status) {
                    400 => 'invalid_json',
                    401 => 'unauthenticated',
                    403 => 'forbidden',
                    404 => 'not_found',
                    405 => 'method_not_allowed',
                    409 => 'state_conflict',
                    413 => 'payload_too_large',
                    415 => 'unsupported_media_type',
                    419 => 'csrf_mismatch',
                    429 => 'rate_limited',
                    503 => 'service_unavailable',
                    default => 'internal_error',
                };

                return ApiError::response($request, $status, $code, $e->getMessage() ?: 'Request could not be completed.', [], $e->getHeaders());
            }

            return ApiError::response($request, 500, 'internal_error', 'An unexpected error occurred.');
        });

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return $response;
            }

            $status = $response->getStatusCode();

            if ($status === 404) {
                return Inertia::render('errors/not-found', [
                    'requestId' => ApiError::resolveRequestId($request),
                ])->toResponse($request)->setStatusCode(404);
            }

            if ($status === 500 && ! config('app.debug')) {
                return Inertia::render('errors/server-error', [
                    'requestId' => ApiError::resolveRequestId($request),
                ])->toResponse($request)->setStatusCode(500);
            }

            return $response;
        });
    })->create();
