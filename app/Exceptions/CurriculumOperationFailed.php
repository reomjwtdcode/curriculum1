<?php

namespace App\Exceptions;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class CurriculumOperationFailed extends RuntimeException
{
    public function __construct(
        public readonly string $field,
        string $message,
        private readonly string $logMessage,
        Throwable $previous,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function report(): bool
    {
        // Never log document contents, tokens, or private storage paths.
        Log::error($this->logMessage, ['exception' => get_class($this->getPrevious())]);

        return true;
    }
}
