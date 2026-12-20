<?php

declare(strict_types=1);

namespace App\Service;

interface EmailSenderInterface
{
    public function isAvailable(): bool;

    public function sendVerificationCode(string $email, string $code): void;

    public function sendPasswordResetCode(string $email, string $code): void;

    public function sendAlreadyRegisteredNotice(string $email): void;
}
