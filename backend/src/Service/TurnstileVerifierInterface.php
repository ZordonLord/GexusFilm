<?php

declare(strict_types=1);

namespace App\Service;

interface TurnstileVerifierInterface
{
    public function verify(string $token, string $remoteIp, string $expectedAction): bool;
}
