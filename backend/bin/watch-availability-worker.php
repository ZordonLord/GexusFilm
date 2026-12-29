<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use App\Database;
use App\Repository\WatchAvailabilityRepository;
use App\Watch\WatchAvailabilityWorker;
use GuzzleHttp\Client;

$args = array_slice($argv, 1);
$limit = 20;

foreach ($args as $arg) {
    if ($arg === '--once') {
        continue;
    }

    if ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, 'Использование: php bin/watch-availability-worker.php [--once] [--limit=N]' . PHP_EOL);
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
    $config = watch_availability_config();
    $client = new Client([
        'http_errors' => false,
        'allow_redirects' => false,
        'verify' => tmdb_ca_bundle() ?? true,
    ]);
    $worker = new WatchAvailabilityWorker(
        new WatchAvailabilityRepository(Database::connect()),
        movie_service(),
        tv_service(),
        $client,
        $config['enabled_providers'],
        $config['request_timeout_seconds'],
    );
    $stats = $worker->runOnce($limit);
    $parts = [];
    foreach ($stats['results'] as $status => $count) {
        $parts[] = $status . '=' . $count;
    }

    fwrite(STDOUT, sprintf(
        'watch-availability-worker: claimed=%d, recovered=%d, results=%s' . PHP_EOL,
        $stats['claimed'],
        $stats['recovered'],
        $parts === [] ? '-' : implode(',', $parts),
    ));
} catch (Throwable $exception) {
    fwrite(STDERR, 'watch-availability-worker failed: ' . $exception::class . PHP_EOL);
    exit(1);
}
