<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/config.php';

use App\Database;
use App\Infrastructure\Mail\EmailOutboxWorker;
use App\Infrastructure\Mail\SmtpEmailSender;
use App\Repository\EmailOutboxRepository;

$args = array_slice($argv, 1);
$limit = 20;

foreach ($args as $arg) {
    if ($arg === '--once') {
        continue;
    }

    if ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, 'Использование: php bin/mail-worker.php [--once] [--limit=N]' . PHP_EOL);
        exit(0);
    }

    if (str_starts_with($arg, '--limit=')) {
        $rawLimit = substr($arg, strlen('--limit='));
        if (!ctype_digit($rawLimit) || (int) $rawLimit < 1 || (int) $rawLimit > 100) {
            fwrite(STDERR, '--limit должен быть целым числом от 1 до 100.' . PHP_EOL);
            exit(2);
        }
        $limit = (int) $rawLimit;
        continue;
    }

    fwrite(STDERR, 'Неизвестный аргумент: ' . $arg . PHP_EOL);
    exit(2);
}

try {
    $sender = new SmtpEmailSender(email_delivery_config());
    $worker = new EmailOutboxWorker(
        new EmailOutboxRepository(Database::connect()),
        $sender,
    );
    $stats = $worker->runOnce($limit);

    fwrite(STDOUT, sprintf(
        'mail-worker: claimed=%d, sent=%d, retried=%d, failed=%d, recovered=%d, pruned=%d' . PHP_EOL,
        $stats['claimed'],
        $stats['sent'],
        $stats['retried'],
        $stats['failed'],
        $stats['recovered'],
        $stats['pruned'],
    ));
} catch (Throwable $exception) {
    fwrite(STDERR, 'mail-worker failed: ' . $exception::class . PHP_EOL);
    exit(1);
}
