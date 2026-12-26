<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\ServiceUnavailableException;
use App\Exception\UpstreamDataException;
use App\Exception\UpstreamException;
use App\Exception\UpstreamTimeoutException;
use App\Exception\NotFoundException;
use App\Http\ExceptionHandler;
use App\Infrastructure\Resilience\CircuitBreaker;
use App\Infrastructure\Resilience\FileRequestLimiter;
use App\Infrastructure\Resilience\FileSingleflight;
use App\Infrastructure\Resilience\ProtectedContentSource;
use App\Tests\Support\StubContentSource;
use PHPUnit\Framework\TestCase;

final class ResilienceTest extends TestCase
{
    public function testUpstreamTimeoutIsMappedToSafeGatewayTimeout(): void
    {
        ob_start();
        ExceptionHandler::handle(new UpstreamTimeoutException('private transport details'));
        $body = ob_get_clean();

        self::assertSame(504, http_response_code());
        self::assertStringContainsString('UPSTREAM_TIMEOUT', $body);
        self::assertStringNotContainsString('private transport details', $body);
    }

    public function testUpstreamErrorIsMappedToSafeBadGateway(): void
    {
        ob_start();
        ExceptionHandler::handle(new UpstreamException('private upstream details'));
        $body = ob_get_clean();

        self::assertSame(502, http_response_code());
        self::assertStringContainsString('UPSTREAM_ERROR', $body);
        self::assertStringNotContainsString('private upstream details', $body);
    }

    public function testNotFoundMediaUsesTheNotFoundApiStatus(): void
    {
        ob_start();
        ExceptionHandler::handle(new NotFoundException('private upstream detail'));
        $body = ob_get_clean();

        self::assertSame(404, http_response_code());
        self::assertStringContainsString('NOT_FOUND', $body);
        self::assertStringNotContainsString('private upstream detail', $body);
    }

    public function testSingleflightReusesShortLivedResultForSameKey(): void
    {
        $directory = $this->temporaryDirectory();
        $singleflight = new FileSingleflight($directory, 100, 10);
        $calls = 0;

        $first = $singleflight->run('same-request', function () use (&$calls): array {
            $calls++;

            return ['value' => 'result'];
        });
        $second = $singleflight->run('same-request', function () use (&$calls): array {
            $calls++;

            return ['value' => 'unexpected'];
        });

        self::assertSame(['value' => 'result'], $first);
        self::assertSame($first, $second);
        self::assertSame(1, $calls);
        $this->removeDirectory($directory);
    }

    public function testSingleflightKeepsDifferentKeysIndependent(): void
    {
        $directory = $this->temporaryDirectory();
        $singleflight = new FileSingleflight($directory, 100, 10);

        self::assertSame(['value' => 1], $singleflight->run('request-one', static fn (): array => ['value' => 1]));
        self::assertSame(['value' => 2], $singleflight->run('request-two', static fn (): array => ['value' => 2]));
        $this->removeDirectory($directory);
    }

    public function testSingleflightPrunesOnlyStaleCoordinationFiles(): void
    {
        $directory = $this->temporaryDirectory();
        $oldHash = str_repeat('a', 64);
        $freshHash = str_repeat('b', 64);
        $oldFiles = [
            $directory . '/singleflight-' . $oldHash . '.json',
            $directory . '/singleflight-' . $oldHash . '.lock',
            $directory . '/singleflight-' . $oldHash . '.json.' . getmypid() . '.tmp',
        ];
        $freshFile = $directory . '/singleflight-' . $freshHash . '.json';
        $stateFile = $directory . '/circuit.json';

        foreach ($oldFiles as $path) {
            file_put_contents($path, '{}');
            touch($path, time() - 7200);
        }
        file_put_contents($freshFile, '{}');
        file_put_contents($stateFile, '{}');

        $singleflight = new FileSingleflight($directory, 100, 10);

        self::assertSame(3, $singleflight->pruneStaleFiles(60, true));
        foreach ($oldFiles as $path) {
            self::assertFileExists($path);
        }

        self::assertSame(3, $singleflight->pruneStaleFiles(60));
        foreach ($oldFiles as $path) {
            self::assertFileDoesNotExist($path);
        }
        self::assertFileExists($freshFile);
        self::assertFileExists($stateFile);

        $this->removeDirectory($directory);
    }

    public function testSingleflightStatsCountsFilesAndBytes(): void
    {
        $directory = $this->temporaryDirectory();
        file_put_contents($directory . '/singleflight-' . str_repeat('a', 64) . '.json', '{"value":1}');
        file_put_contents($directory . '/circuit.json', '{}');

        $singleflight = new FileSingleflight($directory, 100, 10);
        $stats = $singleflight->stats();

        self::assertTrue($stats['available']);
        self::assertSame(2, $stats['files']);
        self::assertSame(strlen('{"value":1}') + strlen('{}'), $stats['bytes']);
        $this->removeDirectory($directory);
    }

    public function testSingleflightStatsReportsUnavailableDirectory(): void
    {
        $directory = $this->temporaryDirectory();
        $singleflight = new FileSingleflight($directory, 100, 10);
        $this->removeDirectory($directory);

        self::assertSame(
            ['available' => false, 'bytes' => 0, 'files' => 0],
            $singleflight->stats(),
        );
    }

    public function testProtectedSourceAppliesSingleflightToSourceCalls(): void
    {
        $directory = $this->temporaryDirectory();
        $source = new StubContentSource();
        $protected = new ProtectedContentSource(
            $source,
            new FileSingleflight($directory, 100, 10),
            new FileRequestLimiter($directory, 10, 1, 100),
            new CircuitBreaker($directory, 3, 10),
        );

        self::assertSame(42, $protected->getMovie(42)['id']);
        self::assertSame(42, $protected->getMovie(42)['id']);
        self::assertSame(900, $protected->getMovieCollection(900)['id']);
        $this->removeDirectory($directory);
    }

    public function testCircuitBreakerIgnoresUpstreamDataErrors(): void
    {
        $directory = $this->temporaryDirectory();
        $source = $this->createMock(\App\Service\ContentSourceInterface::class);
        $source->method('getMovie')->willThrowException(new UpstreamDataException('invalid json'));
        $source->method('getMovieCollection')->willReturn(['id' => 900]);
        $protected = new ProtectedContentSource(
            $source,
            new FileSingleflight($directory, 100, 10),
            new FileRequestLimiter($directory, 10, 1, 100),
            new CircuitBreaker($directory, 2, 10),
        );

        for ($attempt = 0; $attempt < 4; $attempt++) {
            try {
                $protected->getMovie(42);
                self::fail('Expected UpstreamDataException');
            } catch (UpstreamDataException) {
            }
        }

        self::assertSame(900, $protected->getMovieCollection(900)['id']);
        $this->removeDirectory($directory);
    }

    public function testCircuitBreakerOpensAfterConfiguredFailures(): void
    {
        $directory = $this->temporaryDirectory();
        $breaker = new CircuitBreaker($directory, 2, 10);

        $breaker->allow();
        $breaker->recordFailure();
        $breaker->allow();
        $breaker->recordFailure();

        $this->expectException(ServiceUnavailableException::class);
        $breaker->allow();
    }

    private function temporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/gexusfilm-resilience-' . bin2hex(random_bytes(4));
        mkdir($directory, 0770, true);

        return $directory;
    }

    private function removeDirectory(string $directory): void
    {
        array_map('unlink', glob($directory . '/*') ?: []);
        rmdir($directory);
    }
}
