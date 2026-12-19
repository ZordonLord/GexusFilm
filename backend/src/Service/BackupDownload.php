<?php

declare(strict_types=1);

namespace App\Service;

final class BackupDownload
{
    /** @param resource $stream
     *  @param callable(): int $finishCallback
     */
    public function __construct(
        public readonly string $name,
        public readonly int $size,
        private $stream,
        private $finishCallback,
    ) {
    }

    public function read(int $length = 65536): string|false
    {
        return fread($this->stream, $length);
    }

    public function isEof(): bool
    {
        return feof($this->stream);
    }

    public function finish(): int
    {
        $callback = $this->finishCallback;
        $this->finishCallback = static fn (): int => 0;

        return (int) $callback();
    }
}
