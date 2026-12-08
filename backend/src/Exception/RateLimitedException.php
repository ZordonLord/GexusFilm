<?php

declare(strict_types=1);

namespace App\Exception;

use Exception;

final class RateLimitedException extends Exception
{
    public function __construct(string $message, public readonly int $retryAfter = 60)
    {
        parent::__construct($message);
    }
}
