<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Repository\EmailOutboxRepositoryInterface;
use App\Service\EmailSenderInterface;

final class OutboxEmailSender implements EmailSenderInterface
{
    /** @param array<string, mixed> $mailConfig */
    public function __construct(
        private EmailOutboxRepositoryInterface $outbox,
        private array $mailConfig,
    ) {
    }

    public function isAvailable(): bool
    {
        return SmtpEmailSender::isConfigured($this->mailConfig);
    }

    public function sendVerificationCode(string $email, string $code): void
    {
        $this->outbox->enqueue('verification', $email, $code);
    }

    public function sendPasswordResetCode(string $email, string $code): void
    {
        $this->outbox->enqueue('password_reset', $email, $code);
    }

    public function sendAlreadyRegisteredNotice(string $email): void
    {
        $this->outbox->enqueue('already_registered', $email);
    }
}
