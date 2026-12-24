<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/config.php';

use App\Database;
use App\Infrastructure\Resilience\FileSingleflight;
use App\Repository\AdminRepository;

const SINGLEFLIGHT_MAX_AGE_SECONDS = 3600;

$args = array_slice($argv, 1);
$dryRun = false;
$batchSize = 10000;

foreach ($args as $arg) {
    if ($arg === '--dry-run') {
        $dryRun = true;
        continue;
    }

    if ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, 'Использование: php bin/cache-prune.php [--dry-run] [--batch-size=N]' . PHP_EOL);
        exit(0);
    }

    if (str_starts_with($arg, '--batch-size=')) {
        $rawBatchSize = substr($arg, strlen('--batch-size='));
        if (!ctype_digit($rawBatchSize) || (int) $rawBatchSize < 1 || (int) $rawBatchSize > 100000) {
            fwrite(STDERR, '--batch-size должен быть целым числом от 1 до 100000.' . PHP_EOL);
            exit(2);
        }
        $batchSize = (int) $rawBatchSize;
        continue;
    }

    fwrite(STDERR, 'Неизвестный аргумент: ' . $arg . PHP_EOL);
    exit(2);
}

try {
    $repository = new AdminRepository(Database::connect());
    $protection = tmdb_protection_config();
    $singleflight = new FileSingleflight(
        $protection['coordination_directory'],
        $protection['singleflight_timeout_ms'],
        $protection['singleflight_result_ttl'],
    );

    if ($dryRun) {
        $stats = $repository->cacheStats();
        $singleflightStale = $singleflight->pruneStaleFiles(SINGLEFLIGHT_MAX_AGE_SECONDS, true);
        fwrite(STDOUT, sprintf(
            'cache-prune: dry-run, rows=%d, expired=%d, singleflight_stale=%d' . PHP_EOL,
            $stats['total_rows'],
            $stats['expired_rows'],
            $singleflightStale,
        ));
        exit(0);
    }

    $deleted = $repository->purgeExpiredCacheBatches($batchSize);
    $singleflightDeleted = $singleflight->pruneStaleFiles(SINGLEFLIGHT_MAX_AGE_SECONDS);
    $stats = $repository->cacheStats();
    fwrite(STDOUT, sprintf(
        'cache-prune: deleted=%d, remaining=%d, expired=%d, singleflight_deleted=%d' . PHP_EOL,
        $deleted,
        $stats['total_rows'],
        $stats['expired_rows'],
        $singleflightDeleted,
    ));
} catch (Throwable $exception) {
    fwrite(STDERR, 'cache-prune failed: ' . $exception::class . PHP_EOL);
    exit(1);
}
