<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Repository\EmailOutboxRepositoryInterface;
use App\Service\EmailSenderInterface;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

final class EmailOutboxWorker
{
    private const MAX_ATTEMPTS = 3;
    private const BACKOFF_SECONDS = [
        1 => 30,
        2 => 120,
    ];

    public function __construct(
        private EmailOutboxRepositoryInterface $outbox,
        private EmailSenderInterface $sender,
    ) {
    }

    /** @return array{claimed: int, sent: int, retried: int, failed: int, recovered: int, pruned: int} */
    public function runOnce(int $limit = 20): array
    {
        if (!$this->sender->isAvailable()) {
            throw new RuntimeException('SMTP delivery is not configured');
        }

        $recovered = $this->outbox->recoverStaleLocks(300, self::MAX_ATTEMPTS);
        $entries = $this->outbox->claimDue($limit);
        $stats = [
            'claimed' => count($entries),
            'sent' => 0,
            'retried' => 0,
            'failed' => 0,
            'recovered' => $recovered,
            'pruned' => 0,
        ];

        foreach ($entries as $entry) {
            try {
                $this->deliver($entry);
            } catch (Throwable $exception) {
                error_log('Email outbox delivery failed: ' . $exception::class);
                $terminal = $entry['attempts'] >= self::MAX_ATTEMPTS;
                $delay = self::BACKOFF_SECONDS[$entry['attempts']] ?? 120;
                $this->outbox->markFailed($entry['id'], $exception::class, $delay, $terminal);

                if ($terminal) {
                    $stats['failed']++;
                } else {
                    $stats['retried']++;
                }

                continue;
            }

            try {
                $this->outbox->markSent($entry['id']);
                $stats['sent']++;
            } catch (Throwable $exception) {
                error_log('Email outbox mark sent failed: ' . $exception::class);
            }
        }

        $stats['pruned'] = $this->outbox->prune(7);

        return $stats;
    }

    /** @param array{id: int, kind: string, recipient: string, code: ?string, attempts: int} $entry */
    private function deliver(array $entry): void
    {
        $code = $entry['code'];

        if ($entry['kind'] === 'verification') {
            $this->requireCode($code, $entry['kind']);
            $this->sender->sendVerificationCode($entry['recipient'], (string) $code);

            return;
        }

        if ($entry['kind'] === 'password_reset') {
            $this->requireCode($code, $entry['kind']);
            $this->sender->sendPasswordResetCode($entry['recipient'], (string) $code);

            return;
        }

        if ($entry['kind'] === 'already_registered') {
            $this->sender->sendAlreadyRegisteredNotice($entry['recipient']);

            return;
        }

        throw new UnexpectedValueException('Unknown email outbox kind');
    }

    private function requireCode(?string $code, string $kind): void
    {
        if ($code === null || preg_match('/\A[0-9]{6}\z/', $code) !== 1) {
            throw new UnexpectedValueException('Missing or invalid email code for kind ' . $kind);
        }
    }
}
