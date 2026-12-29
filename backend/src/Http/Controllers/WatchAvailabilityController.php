<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exception\ValidationException;
use App\Service\WatchAvailabilityService;

final class WatchAvailabilityController
{
    public function __construct(private WatchAvailabilityService $service)
    {
    }

    /** @param array<string, mixed> $params */
    public function get(array $params): array
    {
        $mediaType = (string) ($params['media_type'] ?? '');
        $sourceId = (int) ($params['source_id'] ?? 0);
        $region = strtoupper((string) ($params['region'] ?? 'RU'));

        if (!in_array($mediaType, ['movie', 'tv'], true)) {
            throw new ValidationException('Параметры запроса некорректны', [[
                'field' => 'media_type',
                'issue' => 'unsupported media type',
            ]]);
        }

        if ($sourceId <= 0) {
            throw new ValidationException('Параметры запроса некорректны', [[
                'field' => 'source_id',
                'issue' => 'must be a positive integer',
            ]]);
        }

        if ($region !== 'RU') {
            throw new ValidationException('Параметры запроса некорректны', [[
                'field' => 'region',
                'issue' => 'unsupported region',
            ]]);
        }

        return $this->service->getAvailability($mediaType, $sourceId, $region);
    }
}
