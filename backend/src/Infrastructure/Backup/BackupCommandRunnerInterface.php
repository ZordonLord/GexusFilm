<?php

declare(strict_types=1);

namespace App\Infrastructure\Backup;

interface BackupCommandRunnerInterface
{
    /** @param list<string> $command
     *  @return array{exit_code: int, stdout: string, stderr: string}
     */
    public function run(array $command, ?string $stdin = null): array;
}
