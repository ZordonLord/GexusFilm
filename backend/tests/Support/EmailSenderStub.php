<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Service\EmailSenderInterface;

final class EmailSenderStub implements EmailSenderInterface
{
    /** @var array<string, string> */
    public array $codes = [];
    /** @var array<string, string> */
    public array $passwordResetCodes = [];
    /** @var list<string> */
    public array $alreadyRegisteredNotices = [];
    public int $sentCount = 0;

    public function __construct(public bool $available = true)
    {
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function sendVerificationCode(string $email, string $code): void
    {
        $this->codes[$email] = $code;
        $this->sentCount++;
    }

    public function sendPasswordResetCode(string $email, string $code): void
    {
        $this->passwordResetCodes[$email] = $code;
        $this->sentCount++;
    }

    public function sendAlreadyRegisteredNotice(string $email): void
    {
        $this->alreadyRegisteredNotices[] = $email;
        $this->sentCount++;
    }
}
