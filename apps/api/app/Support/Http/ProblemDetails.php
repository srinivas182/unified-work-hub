<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders API errors as RFC 9457 problem details (`application/problem+json`).
 *
 * Every API error has the same shape, so web and mobile handle them one way:
 * `type`, `title`, `status`, `detail`, `instance`, and `errors` for validation.
 * Internal details (messages of unexpected exceptions, stack traces) are only
 * included when debug mode is on, which is never the case in production.
 */
final class ProblemDetails
{
    public const CONTENT_TYPE = 'application/problem+json';

    private const TYPE_BASE = 'https://docs.unifiedworkhub.app/problems/';

    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*', 'internal/*')) {
            return null;
        }

        [$status, $slug, $title, $detail, $extra] = self::describe($e);

        $body = [
            'type' => self::TYPE_BASE.$slug,
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
            'instance' => '/'.ltrim($request->path(), '/'),
            ...$extra,
        ];

        if ($status >= 500 && (bool) config('app.debug')) {
            $body['debug'] = ['exception' => $e::class, 'message' => $e->getMessage()];
        }

        $headers = ['Content-Type' => self::CONTENT_TYPE];
        if ($e instanceof HttpExceptionInterface) {
            $headers = [...$e->getHeaders(), ...$headers];
        }
        if ($e instanceof ProblemException) {
            $headers = [...$e->headers, ...$headers];
        }

        return new JsonResponse($body, $status, $headers);
    }

    /**
     * @return array{int, string, string, string, array<string, mixed>}
     */
    private static function describe(Throwable $e): array
    {
        return match (true) {
            $e instanceof ProblemException => [$e->status, $e->type, $e->title, $e->detail, $e->extra],
            $e instanceof ValidationException => [
                422, 'validation', 'Some details need fixing', 'Check the highlighted fields and try again.',
                ['errors' => $e->errors()],
            ],
            $e instanceof AuthenticationException => [
                401, 'unauthenticated', 'Please sign in', 'You need to sign in to do this.', [],
            ],
            $e instanceof AuthorizationException => [
                403, 'forbidden', 'Not allowed', 'You do not have permission to do this.', [],
            ],
            $e instanceof ModelNotFoundException => [
                404, 'not-found', 'Not found', 'We could not find what you were looking for.', [],
            ],
            $e instanceof HttpExceptionInterface => self::fromHttp($e),
            default => [
                500, 'server-error', 'Something went wrong', 'Something went wrong on our side. Please try again.', [],
            ],
        };
    }

    /**
     * @return array{int, string, string, string, array<string, mixed>}
     */
    private static function fromHttp(HttpExceptionInterface $e): array
    {
        $status = $e->getStatusCode();

        return match ($status) {
            404 => [404, 'not-found', 'Not found', 'We could not find what you were looking for.', []],
            405 => [405, 'method-not-allowed', 'Not supported', 'This action is not supported here.', []],
            429 => [429, 'too-many-requests', 'Too many requests', 'Please wait a moment and try again.', []],
            503 => [503, 'unavailable', 'Temporarily unavailable', 'The service is temporarily unavailable. Please try again shortly.', []],
            default => [
                $status,
                $status >= 500 ? 'server-error' : 'http-'.$status,
                Response::$statusTexts[$status] ?? 'Error',
                $status >= 500 ? 'Something went wrong on our side. Please try again.' : (Response::$statusTexts[$status] ?? 'Error'),
                [],
            ],
        };
    }
}
