<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Service\AnalyticsService;

final class AnalyticsController
{
    public function __construct(private AnalyticsService $analytics)
    {
    }

    public function getPublicStats(): array
    {
        return $this->analytics->getPublicStats();
    }
}
