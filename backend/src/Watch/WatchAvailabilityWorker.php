<?php

declare(strict_types=1);

namespace App\Watch;

use App\Repository\WatchAvailabilityRepository;
use App\Service\MovieService;
use App\Service\TvService;
use GuzzleHttp\ClientInterface;
use Throwable;

final class WatchAvailabilityWorker
{
    /**
     * @param list<string> $enabledProviders
     */
    public function __construct(
        private WatchAvailabilityRepository $repository,
        private MovieService $movieService,
        private TvService $tvService,
        private ClientInterface $client,
        private array $enabledProviders,
        private int $timeoutSeconds = 5,
        private int $requestDelayMicroseconds = 1000000,
    ) {
    }

    /** @return array{claimed: int, recovered: int, results: array<string, int>} */
    public function runOnce(int $limit = 20): array
    {
        $recovered = $this->repository->recoverStaleLocks();
        $claims = $this->repository->claimDue($limit);
        $results = [];

        foreach ($claims as $claim) {
            $status = $this->processClaim($claim);
            $results[$status] = ($results[$status] ?? 0) + 1;

            if ($this->requestDelayMicroseconds > 0) {
                usleep($this->requestDelayMicroseconds);
            }
        }

        return [
            'claimed' => count($claims),
            'recovered' => $recovered,
            'results' => $results,
        ];
    }

    /** @param array<string, mixed> $claim */
    private function processClaim(array $claim): string
    {
        $id = (int) $claim['id'];
        $providerKey = (string) $claim['provider_key'];
        $provider = WatchProviderRegistry::find($providerKey);

        if (
            $provider === null
            || !in_array($providerKey, $this->enabledProviders, true)
            || ($provider['probe_type'] ?? 'search') !== 'html'
        ) {
            return $this->finish($id, WatchAvailabilityStatus::UNKNOWN, error: 'probe_unavailable');
        }

        $media = $this->loadMedia((string) $claim['media_type'], (int) $claim['tmdb_id']);
        if ($media === null) {
            return $this->finish($id, WatchAvailabilityStatus::UNKNOWN, error: 'media_unavailable');
        }

        try {
            $probe = new HtmlSearchProbe($this->client, $this->timeoutSeconds);
            $result = $probe->probe($provider, $media);

            return $this->finish(
                $id,
                $result['status'],
                $result['found_url'],
                $result['matched_title'],
                $result['confidence'],
                $result['error'],
            );
        } catch (Throwable $exception) {
            error_log('Watch availability probe failed: ' . $exception::class);

            return $this->finish($id, WatchAvailabilityStatus::UNKNOWN, error: 'probe_exception');
        }
    }

    /** @return array<string, mixed>|null */
    private function loadMedia(string $mediaType, int $tmdbId): ?array
    {
        try {
            return $mediaType === 'tv'
                ? $this->tvService->getTvDetails($tmdbId)
                : $this->movieService->getMovieDetails($tmdbId);
        } catch (Throwable $exception) {
            error_log('Watch availability media load failed: ' . $exception::class);

            return null;
        }
    }

    private function finish(
        int $id,
        string $status,
        ?string $foundUrl = null,
        ?string $matchedTitle = null,
        int $confidence = 0,
        ?string $error = null,
    ): string {
        $this->repository->complete(
            $id,
            $status,
            $foundUrl,
            $matchedTitle,
            $confidence,
            WatchAvailabilityStatus::ttlSeconds($status),
            $error,
        );

        return $status;
    }
}
