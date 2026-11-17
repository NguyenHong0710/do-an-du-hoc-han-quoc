<?php
namespace App\Support\HpAi;
final class AiUnavailable extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status = 503, public readonly string $reason = 'unavailable')
    {
        parent::__construct($message);
    }
}
