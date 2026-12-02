<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class ApiExceptionHandler
{
    /**
     * Render an API exception into the standard error envelope.
     */
    public function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return null;
        }

        if ($e instanceof ApiError) {
            return $e->render();
        }

        if ($e instanceof ValidationException) {
            return $this->error(
                'validation_failed',
                $e->getMessage() ?: 'The given data was invalid.',
                422,
                collect($e->errors())
                    ->map(fn (array $messages) => $messages[0] ?? 'invalid')
                    ->all(),
            );
        }

        if ($e instanceof AuthenticationException) {
            return $this->error('unauthenticated', $e->getMessage() ?: 'Unauthenticated.', 401);
        }

        if ($e instanceof AuthorizationException) {
            return $this->error('forbidden', $e->getMessage() ?: 'This action is unauthorized.', 403);
        }

        if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
            return $this->error('not_found', $e->getMessage() ?: 'Resource not found.', 404);
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();

            return $this->error(
                $this->codeForStatus($status),
                $e->getMessage() ?: $this->messageForStatus($status),
                $status,
            );
        }

        return $this->error(
            'server_error',
            config('app.debug') ? ($e->getMessage() ?: 'Server error.') : 'Server error.',
            500,
        );
    }

    /**
     * @param  array<string, string>|null  $fields
     */
    private function error(string $code, string $message, int $status, ?array $fields = null): JsonResponse
    {
        $error = [
            'code' => $code,
            'message' => $message,
        ];

        if ($fields !== null) {
            $error['fields'] = $fields;
        }

        return response()->json(['error' => $error], $status);
    }

    private function codeForStatus(int $status): string
    {
        return match ($status) {
            401 => 'unauthenticated',
            403 => 'forbidden',
            404 => 'not_found',
            409 => 'conflict',
            422 => 'validation_failed',
            429 => 'too_many_requests',
            default => $status >= 500 ? 'server_error' : 'http_error',
        };
    }

    private function messageForStatus(int $status): string
    {
        return match ($status) {
            401 => 'Unauthenticated.',
            403 => 'This action is unauthorized.',
            404 => 'Resource not found.',
            409 => 'Conflict.',
            422 => 'The given data was invalid.',
            429 => 'Too many requests.',
            default => $status >= 500 ? 'Server error.' : 'Request failed.',
        };
    }
}
