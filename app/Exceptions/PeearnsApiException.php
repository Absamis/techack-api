<?php

namespace App\Exceptions;

use RuntimeException;

class PeearnsApiException extends RuntimeException
{
    /**
     * Create a new Peearns API exception instance.
     *
     * @param  array<int|string, mixed>  $errors
     */
    public function __construct(
        string $message,
        public readonly int $statusCode = 502,
        public readonly array $errors = [],
        public readonly ?string $peearnsStatus = null,
    ) {
        parent::__construct($message, $statusCode);
    }
}
