<?php

declare(strict_types=1);

namespace App\Service;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;

final class AnalyticsService
{
    private const CACHE_TTL_SECONDS = 60;
    private const CACHE_FILE = 'gexusfilm-analytics-public.json';

    public function __construct(
        private ?ClientInterface $client = null,
        private ?string $cachePath = null,
    ) {
    }

    public function getPublicStats(): array
    {
        $cached = $this->readCache();
        if ($cached !== null) {
            return $cached;
        }

        $baseUrl = rtrim(\env_value('UMAMI_API_URL'), '/');
        $websiteId = \env_value('UMAMI_WEBSITE_ID');
        $apiKey = \env_value('UMAMI_API_KEY');

        if ($baseUrl === '' || $websiteId === '' || $apiKey === '') {
            return ['available' => false];
        }

        try {
            $client = $this->client ?? new Client([
                'timeout' => 5,
                'connect_timeout' => 3,
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Accept' => 'application/json',
                ],
            ]);

            $timezone = \env_value('ANALYTICS_TIMEZONE', 'Europe/Moscow');
            $active = $this->getJson($client, $baseUrl . '/api/websites/' . $websiteId . '/active');
            $day = $this->getJson($client, $baseUrl . '/api/websites/' . $websiteId . '/stats', [
                'period' => '24h',
                'timezone' => $timezone,
            ]);
            $month = $this->getJson($client, $baseUrl . '/api/websites/' . $websiteId . '/stats', [
                'period' => '30d',
                'timezone' => $timezone,
            ]);

            $stats = [
                'available' => true,
                'online' => max(0, (int) ($active['visitors'] ?? 0)),
                'day' => $this->normalizeStats($day),
                'month' => $this->normalizeStats($month),
                'updated_at' => gmdate('c'),
            ];

            $this->writeCache($stats);

            return $stats;
        } catch (\Throwable $exception) {
            error_log('Umami analytics request failed: ' . $exception->getMessage());

            return $this->readCache(true) ?? ['available' => false];
        }
    }

    private function getJson(ClientInterface $client, string $url, array $query = []): array
    {
        $options = $query === [] ? [] : ['query' => $query];
        $response = $client->request('GET', $url, $options);
        $data = json_decode((string) $response->getBody(), true, 32, JSON_THROW_ON_ERROR);

        return is_array($data) ? $data : [];
    }

    private function normalizeStats(array $stats): array
    {
        return [
            'visitors' => max(0, (int) ($stats['visitors'] ?? 0)),
            'pageviews' => max(0, (int) ($stats['pageviews'] ?? 0)),
        ];
    }

    private function readCache(bool $allowStale = false): ?array
    {
        $path = $this->getCachePath();
        if (!is_file($path)) {
            return null;
        }

        if (!$allowStale) {
            $modifiedAt = filemtime($path);
            if ($modifiedAt === false || time() - $modifiedAt > self::CACHE_TTL_SECONDS) {
                return null;
            }
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data) || ($data['available'] ?? false) !== true) {
            return null;
        }

        return $data;
    }

    private function writeCache(array $stats): void
    {
        $path = $this->getCachePath();
        file_put_contents(
            $path,
            json_encode($stats, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX,
        );
    }

    private function getCachePath(): string
    {
        return $this->cachePath
            ?? sys_get_temp_dir() . DIRECTORY_SEPARATOR . self::CACHE_FILE;
    }
}
