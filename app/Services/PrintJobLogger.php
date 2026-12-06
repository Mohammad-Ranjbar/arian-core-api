<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Throwable;

class PrintJobLogger
{
    public function error(string $message, Throwable $exception, array $context = []): void
    {
        try {
            Log::channel('single')->error($message, $context + ['exception' => $exception]);
        } catch (Throwable $loggingError) {
            // The file logger can fail for the same filesystem problem as the job.
            @error_log($message.' '.json_encode($context + [
                'exception' => $exception::class,
                'error' => $exception->getMessage(),
                'laravel_log_error' => strtok($loggingError->getMessage(), "\n"),
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        }
    }
}
