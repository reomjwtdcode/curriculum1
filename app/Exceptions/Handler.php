<?php

namespace App\Exceptions;

use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Access\AccountManager;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Validation\ValidationException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
        // The Super Admin's temporary password for someone else (Add user, Reset password, MD/32).
        'temporary_password',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->renderable(function (Throwable $exception, $request) {
            if (! $request->expectsJson() || ! ($request->is('/') || $request->is('curricula/*'))) {
                return null;
            }
            $errors = null;
            $status = 500;
            $message = 'The request could not be completed. Please try again.';
            if ($exception instanceof CurriculumOperationFailed) {
                $message = $exception->getMessage();
                $errors = [$exception->field => [$message]];
            } elseif ($exception instanceof ValidationException) {
                $status = 422;
                $message = 'Check the highlighted fields.';
                $errors = $exception->errors();
            } elseif ($exception instanceof AuthenticationException) {
                // E.g. a session ended because the password changed elsewhere (OwnLoginSession, MD/32).
                $status = 401;
                $message = AccountManager::SIGN_IN_REQUIRED;
            } elseif ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                $status = $exception->getStatusCode();
                $message = match ($status) {
                    403 => 'You do not have permission to perform this action.',
                    419 => 'Your session expired. Refresh the page before trying again.',
                    429 => 'Too many requests. Please wait a minute and try again.',
                    413 => 'The upload is too large. Choose a PDF up to 2 MB.',
                    default => 'The request could not be completed. Please try again.',
                };
            }

            $headers = $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                ? $exception->getHeaders() : [];

            return (new ModuleResponse(null, $message, false, $errors))
                ->response()->setStatusCode($status)->withHeaders($headers);
        });
        $this->reportable(function (Throwable $e) {
            //
        });
    }
}
