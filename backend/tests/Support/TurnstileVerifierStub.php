<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Service\TurnstileVerifierInterface;

final class TurnstileVerifierStub implements TurnstileVerifierInterface
{
    public function __construct(private bool $accepted = true)
    {
    }

    public function verify(string $token, string $remoteIp, string $expectedAction): bool
    {
        return $this->accepted
            && $token === 'valid-captcha'
            && in_array($expectedAction, ['register', 'email', 'forgot', 'comment'], true);
    }
}
