<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Service\EmailSenderInterface;
use RuntimeException;

final class FailingEmailSenderStub implements EmailSenderInterface
{
    public function isAvailable(): bool
    {
        return true;
    }

    public function sendVerificationCode(string $email, string $code): void
    {
        throw new RuntimeException('SMTP unavailable');
    }

    public function sendPasswordResetCode(string $email, string $code): void
    {
        throw new RuntimeException('SMTP unavailable');
    }

    public function sendAlreadyRegisteredNotice(string $email): void
    {
        throw new RuntimeException('SMTP unavailable');
    }
}
