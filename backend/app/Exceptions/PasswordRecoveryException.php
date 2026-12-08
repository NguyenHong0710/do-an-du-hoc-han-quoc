<?php

namespace App\Exceptions;

use RuntimeException;

class PasswordRecoveryException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly int $retryAfter = 0)
    {
        parent::__construct($message);
    }
}
