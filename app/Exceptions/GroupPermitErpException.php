<?php

namespace App\Exceptions;

use App\Models\RestErpJob;
use RuntimeException;

final class GroupPermitErpException extends RuntimeException
{
    public function __construct(
        public readonly string $endpoint,
        public readonly string $billCode,
        public readonly array $error,
        public readonly int $httpStatus,
        public readonly ?RestErpJob $attempt = null,
    ) {
        parent::__construct($error['message']);
    }

    public function responseData(): array
    {
        return [
            'message' => $this->getMessage(),
            'error' => $this->error,
            'endpoint' => $this->endpoint,
            'bill_of_lading_code' => $this->billCode,
        ];
    }
}
