<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\WatchAvailabilityRepository;
use App\Watch\WatchAvailabilityStatus;
use App\Watch\WatchProviderRegistry;
use DateTimeImmutable;
use InvalidArgumentException;

final class WatchAvailabilityService
{
    /**
     * @param list<string> $probeEnabledProviders
     */
    public function __construct(
        private ?WatchAvailabilityRepository $repository,
        private array $probeEnabledProviders = [],
        private int $maxPending = 300,
    ) {
    }

    /** @return array<string, mixed> */
    public function getAvailability(string $mediaType, int $tmdbId, string $region = 'RU'): array
    {
        if (!in_array($mediaType, ['movie', 'tv'], true)) {
            throw new InvalidArgumentException('Unsupported media type');
        }

        if ($tmdbId <= 0) {
            throw new InvalidArgumentException('Media ID must be positive');
        }

        $region = strtoupper($region);
        if (!WatchProviderRegistry::isSupportedRegion($region)) {
            throw new InvalidArgumentException('Unsupported region');
        }

        $providers = WatchProviderRegistry::forRegion($region);
        $probeKeys = $this->probeKeys($providers);

        if ($this->repository === null) {
            return $this->buildResponse($region, $providers, [], $probeKeys);
        }

        $checks = $this->repository->findForMedia($mediaType, $tmdbId, $region);
        $dueKeys = [];
        foreach ($probeKeys as $key) {
            $check = $checks[$key] ?? null;
            if ($check === null || (!$check['fresh'] && !in_array($check['status'], ['pending', 'checking'], true))) {
                $dueKeys[] = $key;
            }
        }

        if ($dueKeys !== []) {
            $this->repository->enqueueDue($mediaType, $tmdbId, $region, $dueKeys, $this->maxPending);
            $checks = $this->repository->findForMedia($mediaType, $tmdbId, $region);
        }

        return $this->buildResponse($region, $providers, $checks, $probeKeys);
    }

    /**
     * @param list<array<string, mixed>> $providers
     * @return list<string>
     */
    private function probeKeys(array $providers): array
    {
        $providerKeys = array_column($providers, 'key');

        return array_values(array_intersect($providerKeys, $this->probeEnabledProviders));
    }

    /**
     * @param list<array<string, mixed>> $providers
     * @param array<string, array<string, mixed>> $checks
     * @param list<string> $probeKeys
     * @return array<string, mixed>
     */
    private function buildResponse(string $region, array $providers, array $checks, array $probeKeys): array
    {
        $result = [];
        $pending = [];
        $checkedAt = null;
        $hasChecked = false;

        foreach ($providers as $provider) {
            $key = (string) $provider['key'];
            $check = $checks[$key] ?? null;
            $fresh = $check !== null && $check['fresh'];
            $availability = WatchAvailabilityStatus::UNVERIFIED;
            $href = null;
            $checked = null;
            $source = null;

            if ($fresh) {
                $availability = $check['status'] === WatchAvailabilityStatus::CHECKING
                    ? WatchAvailabilityStatus::PENDING
                    : $check['status'];
                $href = WatchAvailabilityStatus::isHighlighted($availability)
                    ? $check['found_url']
                    : null;
                $checked = $this->isoDate($check['checked_at']);
                $source = $check['source'];
                if ($availability === WatchAvailabilityStatus::PENDING) {
                    $pending[] = $key;
                }
                if ($availability !== WatchAvailabilityStatus::PENDING) {
                    $hasChecked = true;
                    if ($checked !== null && ($checkedAt === null || $checked > $checkedAt)) {
                        $checkedAt = $checked;
                    }
                }
            }

            $result[] = WatchProviderRegistry::publicMetadata($provider) + [
                'availability' => $availability,
                'href' => $href,
                'link_kind' => $href !== null ? 'found' : 'search',
                'checked_at' => $checked,
                'source' => $source,
                'probe_enabled' => in_array($key, $probeKeys, true),
            ];
        }

        if ($pending !== []) {
            $status = $hasChecked ? 'partial' : 'pending';
        } else {
            $status = 'ready';
        }

        return [
            'region' => $region,
            'status' => $status,
            'checked_at' => $checkedAt,
            'providers' => $result,
            'pending' => $pending,
        ];
    }

    private function isoDate(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable($value))->format(DATE_ATOM);
        } catch (\Throwable) {
            return null;
        }
    }
}
