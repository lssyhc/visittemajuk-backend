<?php

declare(strict_types=1);

use App\Http\Middleware\ForceJsonResponse;
use App\Http\Responses\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->throttleApi();
        $middleware->api(prepend: [
            ForceJsonResponse::class,
        ]);
        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $serverErrorMessage = 'Terjadi kesalahan pada server. Silakan coba lagi nanti.';

        $exceptions->shouldRenderJsonWhen(function (Request $request, Throwable $e): bool {
            return $request->expectsJson() || $request->is('api/*');
        });

        $exceptions->renderable(function (AuthenticationException $e, Request $request): ?JsonResponse {
            if ($request->expectsJson() || $request->is('api/*')) {
                return ApiResponse::error('Anda belum terautentikasi.', Response::HTTP_UNAUTHORIZED);
            }

            return null;
        });

        $exceptions->renderable(function (ValidationException $e, Request $request): ?JsonResponse {
            if ($request->expectsJson() || $request->is('api/*')) {
                return ApiResponse::error(
                    message: 'Data yang diberikan tidak valid.',
                    status: Response::HTTP_UNPROCESSABLE_ENTITY,
                    errors: $e->errors(),
                );
            }

            return null;
        });

        $exceptions->renderable(function (HttpExceptionInterface $e, Request $request) use ($serverErrorMessage): ?JsonResponse {
            if ($request->expectsJson() || $request->is('api/*')) {
                $statusCode = $e->getStatusCode();
                $message = match ($statusCode) {
                    Response::HTTP_UNAUTHORIZED => 'Anda belum terautentikasi.',
                    Response::HTTP_FORBIDDEN => 'Anda tidak memiliki izin untuk mengakses resource ini.',
                    Response::HTTP_NOT_FOUND => 'Rute tidak ditemukan.',
                    Response::HTTP_METHOD_NOT_ALLOWED => 'Metode HTTP tidak diizinkan.',
                    Response::HTTP_REQUEST_ENTITY_TOO_LARGE => 'Ukuran data yang dikirim terlalu besar.',
                    Response::HTTP_TOO_MANY_REQUESTS => 'Terlalu banyak percobaan. Silakan coba lagi nanti.',
                    Response::HTTP_INTERNAL_SERVER_ERROR => $serverErrorMessage,
                    Response::HTTP_SERVICE_UNAVAILABLE => 'Layanan sedang tidak tersedia. Silakan coba lagi nanti.',
                    default => 'Terjadi kesalahan.',
                };

                $response = ApiResponse::error($message, $statusCode);
                $response->headers->add($e->getHeaders());

                if ($statusCode === Response::HTTP_TOO_MANY_REQUESTS && ! $response->headers->has('Retry-After')) {
                    $response->headers->set('Retry-After', '60');
                }

                return $response;
            }

            return null;
        });

        $exceptions->renderable(function (Throwable $e, Request $request) use ($serverErrorMessage): ?JsonResponse {
            if (! $request->expectsJson() && ! $request->is('api/*')) {
                return null;
            }

            if ($e instanceof HttpResponseException) {
                return null;
            }

            $meta = config('app.debug') ? [
                'debug' => [
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ],
            ] : [];

            return ApiResponse::error(
                message: $serverErrorMessage,
                status: Response::HTTP_INTERNAL_SERVER_ERROR,
                meta: $meta,
            );
        });
    })->create();
