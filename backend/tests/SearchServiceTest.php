<?php

declare(strict_types=1);

namespace App\Tests;

use App\Repository\SearchRepository;
use App\Repository\MovieRepository;
use App\Service\SearchService;
use App\Tests\Support\StubContentSource;
use PHPUnit\Framework\TestCase;

final class SearchServiceTest extends TestCase
{
    /**
     * @param array<string, array<string, mixed>> $cache
     */
    private function cachingRepository(array &$cache): MovieRepository
    {
        $repository = $this->createMock(MovieRepository::class);
        $repository->method('getCachedResponse')->willReturnCallback(
            static function (string $key) use (&$cache): ?array {
                return $cache[$key] ?? null;
            },
        );
        $repository->method('saveCachedResponse')->willReturnCallback(
            static function (string $key, array $response, int $ttlMinutes) use (&$cache): void {
                $cache[$key] = $response;
            },
        );
        $repository->method('saveMovieSummaries')->willReturn([]);
        $repository->method('saveTvSummaries')->willReturn([]);

        return $repository;
    }

    /**
     * @param list<array<string, mixed>> $results
     * @return array<string, mixed>
     */
    private function discoverPage(int $page, array $results, int $totalPages, int $totalResults): array
    {
        return [
            'page' => $page,
            'results' => $results,
            'total_pages' => $totalPages,
            'total_results' => $totalResults,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function russianMovies(int $upstreamPage, int $count = 20): array
    {
        return array_map(
            static fn (int $item): array => [
                'id' => (($upstreamPage - 1) * 20) + $item,
                'title' => 'Фильм ' . (($upstreamPage - 1) * 20 + $item),
            ],
            range(1, $count),
        );
    }

    public function testDiscoverUsesTmdbEvenWhenPostgresHasLocalResults(): void
    {
        $source = new StubContentSource();
        $source->discoverMovieResponses[1] = [
            'page' => 1,
            'results' => [['id' => 5, 'title' => 'Найденный фильм']],
            'total_pages' => 1,
            'total_results' => 1,
        ];
        $mediaRepository = $this->createMock(MovieRepository::class);
        $mediaRepository->expects(self::never())->method('discoverMedia');
        $mediaRepository->method('getCachedResponse')->willReturn(null);
        $mediaRepository->expects(self::once())->method('saveMovieSummaries');
        $mediaRepository->method('saveCachedResponse');
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        $result = $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
        ]);

        self::assertSame('Найденный фильм', $result['results'][0]['title']);
        self::assertCount(1, $source->discoverMovieRequests);
    }

    public function testDiscoverPassesFiltersAndSortToTmdbWhenPostgresIsAvailable(): void
    {
        $source = new StubContentSource();
        $mediaRepository = $this->createMock(MovieRepository::class);
        $mediaRepository->expects(self::never())->method('discoverMedia');
        $mediaRepository->method('getCachedResponse')->willReturn(null);
        $mediaRepository->method('saveCachedResponse');
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'year.desc',
            'genre_ids' => [28],
            'min_rating' => 7.5,
        ]);

        self::assertSame('primary_release_date.desc', $source->lastDiscoverMovieParams['sort_by']);
        self::assertSame('28', $source->lastDiscoverMovieParams['with_genres']);
        self::assertSame(7.5, $source->lastDiscoverMovieParams['vote_average.gte']);
        self::assertSame(10, $source->lastDiscoverMovieParams['vote_count.gte']);
    }

    public function testDiscoverReturnsRequestedPageFromCumulativeFilteredFeed(): void
    {
        $source = new StubContentSource();
        foreach ([1, 2] as $upstreamPage) {
            $source->discoverMovieResponses[$upstreamPage] = $this->discoverPage(
                $upstreamPage,
                $this->russianMovies($upstreamPage),
                2,
                40,
            );
        }
        $cache = [];
        $mediaRepository = $this->cachingRepository($cache);
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        $first = $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
        ]);
        $second = $service->discover([
            'type' => 'movie',
            'page' => 2,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
        ]);

        self::assertSame(1, $first['results'][0]['id']);
        self::assertSame(2, $second['page']);
        self::assertSame(21, $second['results'][0]['id']);
        self::assertSame([1, 2], array_column($source->discoverMovieRequests, 'page'));
    }

    public function testDiscoverUsesTmdbTotalPagesToLimitCatalogPagination(): void
    {
        $source = new StubContentSource();
        foreach ([1, 2] as $upstreamPage) {
            $source->discoverMovieResponses[$upstreamPage] = $this->discoverPage(
                $upstreamPage,
                $this->russianMovies($upstreamPage),
                2,
                40,
            );
        }
        $mediaRepository = $this->createMock(MovieRepository::class);
        $mediaRepository->method('getCachedResponse')->willReturn(null);
        $mediaRepository->method('saveCachedResponse');
        $mediaRepository->method('saveMovieSummaries')->willReturn([]);
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        $result = $service->discover([
            'type' => 'movie',
            'page' => 2,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
        ]);

        self::assertSame(2, $result['total_pages']);
        self::assertSame(21, $result['results'][0]['id']);
        self::assertSame([1, 2], array_column($source->discoverMovieRequests, 'page'));
    }

    public function testDiscoverMapsTmdbTotalPagesToRequestedPageSize(): void
    {
        $source = new StubContentSource();
        foreach ([1, 2] as $upstreamPage) {
            $source->discoverMovieResponses[$upstreamPage] = [
                'page' => $upstreamPage,
                'results' => array_map(
                    static fn (int $id): array => ['id' => (($upstreamPage - 1) * 20) + $id, 'title' => 'Фильм ' . $id],
                    range(1, 20),
                ),
                'total_pages' => 7,
                'total_results' => 1000,
            ];
        }
        $mediaRepository = $this->createMock(MovieRepository::class);
        $mediaRepository->method('getCachedResponse')->willReturn(null);
        $mediaRepository->method('saveCachedResponse');
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        $result = $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 40,
            'sort_by' => 'popularity.desc',
        ]);

        self::assertSame(4, $result['total_pages']);
    }

    public function testDiscoverStopsScanningAfterPerRequestPageLimitAndContinuesFromCache(): void
    {
        $source = new StubContentSource();
        foreach (range(1, 50) as $upstreamPage) {
            $results = $upstreamPage >= 31 ? $this->russianMovies($upstreamPage) : [
                ['id' => $upstreamPage * 100, 'title' => 'Foreign ' . $upstreamPage],
            ];
            $source->discoverMovieResponses[$upstreamPage] = $this->discoverPage(
                $upstreamPage,
                $results,
                50,
                1000,
            );
        }
        $cache = [];
        $mediaRepository = $this->cachingRepository($cache);
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        $first = $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'year.desc',
        ]);

        self::assertCount(30, $source->discoverMovieRequests);
        self::assertSame([], $first['results']);

        $second = $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'year.desc',
        ]);

        self::assertCount(31, $source->discoverMovieRequests);
        self::assertCount(20, $second['results']);
        self::assertSame(601, $second['results'][0]['id']);
    }

    public function testDiscoverClampsRequestedPageBeyondTmdbLimit(): void
    {
        $source = new StubContentSource();
        $source->discoverMovieResponses[1] = $this->discoverPage(1, [], 500, 10000);
        $mediaRepository = $this->createMock(MovieRepository::class);
        $mediaRepository->method('getCachedResponse')->willReturn(null);
        $mediaRepository->method('saveCachedResponse');
        $mediaRepository->method('saveMovieSummaries')->willReturn([]);
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        $result = $service->discover([
            'type' => 'movie',
            'page' => 501,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
        ]);

        self::assertSame(500, $result['page']);
    }

    public function testDiscoverFillsLargePerPageFromUpstreamPages(): void
    {
        foreach ([40 => [1, 2], 80 => [1, 2, 3, 4]] as $perPage => $expectedPages) {
            $source = new StubContentSource();
            foreach (range(1, 20) as $upstreamPage) {
                $source->discoverMovieResponses[$upstreamPage] = $this->discoverPage(
                    $upstreamPage,
                    $this->russianMovies($upstreamPage),
                    20,
                    400,
                );
            }
            $mediaRepository = $this->createMock(MovieRepository::class);
            $mediaRepository->method('getCachedResponse')->willReturn(null);
            $mediaRepository->method('saveCachedResponse');
            $mediaRepository->method('saveMovieSummaries')->willReturn([]);
            $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

            $result = $service->discover([
                'type' => 'movie',
                'page' => 1,
                'per_page' => $perPage,
                'sort_by' => 'popularity.desc',
            ]);

            self::assertSame($expectedPages, array_column($source->discoverMovieRequests, 'page'));
            self::assertCount($perPage, $result['results']);
            self::assertSame(1, $result['results'][0]['id']);
        }
    }

    public function testDiscoverSlicesNonMultiplePerPageAndKeepsPageOffset(): void
    {
        foreach (
            [
                ['page' => 1, 'first_id' => 1, 'upstream_pages' => [1, 2, 3]],
                ['page' => 2, 'first_id' => 51, 'upstream_pages' => [1, 2, 3, 4, 5]],
            ] as $case
        ) {
            $source = new StubContentSource();
            foreach (range(1, 10) as $upstreamPage) {
                $source->discoverMovieResponses[$upstreamPage] = $this->discoverPage(
                    $upstreamPage,
                    $this->russianMovies($upstreamPage),
                    10,
                    200,
                );
            }
            $mediaRepository = $this->createMock(MovieRepository::class);
            $mediaRepository->method('getCachedResponse')->willReturn(null);
            $mediaRepository->method('saveCachedResponse');
            $mediaRepository->method('saveMovieSummaries')->willReturn([]);
            $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

            $result = $service->discover([
                'type' => 'movie',
                'page' => $case['page'],
                'per_page' => 50,
                'sort_by' => 'popularity.desc',
            ]);

            self::assertCount(50, $result['results']);
            self::assertSame($case['first_id'], $result['results'][0]['id']);
            self::assertSame($case['first_id'] + 49, $result['results'][49]['id']);
            self::assertSame($case['upstream_pages'], array_column($source->discoverMovieRequests, 'page'));
        }
    }

    public function testDiscoverFallsBackToTmdbWhenPostgresIsUnavailable(): void
    {
        $source = new StubContentSource();
        $source->discoverMovieResponses[1] = [
            'page' => 1,
            'results' => [['id' => 5, 'title' => 'Найденный фильм']],
            'total_pages' => 1,
            'total_results' => 1,
        ];
        $service = new SearchService($source, new SearchRepository(null));

        $result = $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
        ]);

        self::assertSame('Найденный фильм', $result['results'][0]['title']);
        self::assertCount(1, $source->discoverMovieRequests);
    }

    public function testDiscoverCacheKeysSeparateFiltersPagesAndState(): void
    {
        $source = new StubContentSource();
        $source->discoverMovieResponses[1] = $this->discoverPage(
            1,
            [['id' => 1, 'title' => 'Русский фильм']],
            1,
            1,
        );
        $mediaRepository = $this->createMock(MovieRepository::class);
        $mediaRepository->expects(self::never())->method('discoverMedia');
        $cacheKeys = [];
        $mediaRepository->method('getCachedResponse')
            ->willReturnCallback(static function (string $key) use (&$cacheKeys): ?array {
                $cacheKeys[] = $key;

                return null;
            });
        $mediaRepository->method('saveCachedResponse');
        $mediaRepository->method('saveMovieSummaries')->willReturn([]);
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        foreach (
            [
                ['genre_ids' => [28], 'page' => 1],
                ['genre_ids' => [35], 'page' => 1],
                ['genre_ids' => [28], 'page' => 2],
            ] as $request
        ) {
            $service->discover($request + [
                'type' => 'movie',
                'per_page' => 20,
                'sort_by' => 'popularity.desc',
            ]);
        }

        $pageKeys = array_values(array_filter(
            $cacheKeys,
            static fn (string $key): bool => str_starts_with($key, 'cache:discover-tmdb-ru-title-v3:'),
        ));
        $stateKeys = array_values(array_filter(
            $cacheKeys,
            static fn (string $key): bool => str_starts_with($key, 'cache:discover-ru-title-state-v2:'),
        ));
        self::assertCount(3, array_unique($pageKeys));
        self::assertCount(2, array_unique($stateKeys));
        self::assertCount(3, $source->discoverMovieRequests);
    }

    public function testDiscoverFillsPageWhenMostUpstreamTitlesHaveNoRussianName(): void
    {
        $source = new StubContentSource();
        $source->discoverMovieResponses[1] = $this->discoverPage(1, [
            ['id' => 101, 'title' => 'Foreign One'],
            ['id' => 102, 'title' => 'Иностранный фильм'],
        ], 4, 80);
        $source->discoverMovieResponses[2] = $this->discoverPage(2, [
            ['id' => 103, 'title' => '千と千尋の神隠し'],
            ['id' => 104, 'title' => 'Another Foreign'],
        ], 4, 80);
        $source->discoverMovieResponses[3] = $this->discoverPage(
            3,
            $this->russianMovies(1, 15),
            4,
            80,
        );
        $source->discoverMovieResponses[4] = $this->discoverPage(
            4,
            array_map(
                static fn (int $id): array => ['id' => 200 + $id, 'title' => 'Фильм ' . (200 + $id)],
                range(1, 10),
            ),
            4,
            80,
        );
        $mediaRepository = $this->createMock(MovieRepository::class);
        $mediaRepository->method('getCachedResponse')->willReturn(null);
        $mediaRepository->method('saveCachedResponse');
        $mediaRepository->method('saveMovieSummaries')->willReturn([]);
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        $result = $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'year.desc',
        ]);

        self::assertSame([1, 2, 3, 4], array_column($source->discoverMovieRequests, 'page'));
        self::assertCount(20, $result['results']);
        self::assertSame(2, $result['total_pages']);
        self::assertSame(26, $result['total_results']);
        self::assertSame(102, $result['results'][0]['id']);
        self::assertSame(1, $result['results'][1]['id']);
        self::assertSame(201, $result['results'][16]['id']);
    }

    public function testDiscoverPageTwoContinuesFilteredFeedWithoutDuplicates(): void
    {
        $source = new StubContentSource();
        $source->discoverMovieResponses[1] = $this->discoverPage(1, [
            ['id' => 1, 'title' => 'Foreign One'],
            ['id' => 2, 'title' => 'Русский 1'],
        ], 4, 80);
        $source->discoverMovieResponses[2] = $this->discoverPage(2, [
            ['id' => 3, 'title' => 'Foreign'],
        ], 4, 80);
        $source->discoverMovieResponses[3] = $this->discoverPage(3, $this->russianMovies(1, 15), 4, 80);
        $source->discoverMovieResponses[4] = $this->discoverPage(
            4,
            array_map(
                static fn (int $id): array => ['id' => 200 + $id, 'title' => 'Фильм ' . (200 + $id)],
                range(1, 10),
            ),
            4,
            80,
        );
        $cache = [];
        $mediaRepository = $this->cachingRepository($cache);
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        $first = $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'year.desc',
        ]);
        $second = $service->discover([
            'type' => 'movie',
            'page' => 2,
            'per_page' => 20,
            'sort_by' => 'year.desc',
        ]);

        self::assertCount(20, $first['results']);
        self::assertCount(6, $second['results']);
        self::assertSame([1, 2, 3, 4], array_column($source->discoverMovieRequests, 'page'));
        self::assertSame([], array_intersect(
            array_column($first['results'], 'id'),
            array_column($second['results'], 'id'),
        ));
    }

    public function testDiscoverFiltersOutTitlesWithoutRussianTitle(): void
    {
        $source = new StubContentSource();
        $source->discoverMovieResponses[1] = [
            'page' => 1,
            'results' => [
                ['id' => 1, 'title' => 'Русское название', 'overview' => ''],
                ['id' => 2, 'title' => '千と千尋の神隠し', 'overview' => ''],
                ['id' => 3, 'title' => 'Foreign Movie', 'overview' => 'Описание на русском'],
                ['id' => 4, 'title' => '1917', 'overview' => 'Фильм о Первой мировой войне'],
                ['id' => 5, 'title' => '506', 'overview' => ''],
                ['id' => 6, 'title' => '', 'overview' => 'Русское описание'],
                ['id' => 7, 'name' => 'Игра престолов', 'overview' => ''],
            ],
            'total_pages' => 1,
            'total_results' => 7,
        ];
        $service = new SearchService($source, new SearchRepository(null));

        $result = $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
        ]);

        self::assertSame([1, 4, 7], array_column($result['results'], 'id'));
        self::assertSame(1, $result['total_pages']);
        self::assertSame(3, $result['total_results']);
        self::assertCount(1, $source->discoverMovieRequests);
    }

    public function testDiscoverFiltersTvTitlesWithoutRussianName(): void
    {
        $source = new StubContentSource();
        $source->discoverTvResponses[1] = [
            'page' => 1,
            'results' => [
                ['id' => 11, 'name' => 'Русский сериал'],
                ['id' => 12, 'name' => '我的解放日志'],
                ['id' => 13, 'name' => 'Foreign Show', 'overview' => 'Описание'],
                ['id' => 14, 'name' => '180', 'overview' => 'Русское описание сериала'],
            ],
            'total_pages' => 1,
            'total_results' => 4,
        ];
        $service = new SearchService($source, new SearchRepository(null));

        $result = $service->discover([
            'type' => 'tv',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
        ]);

        self::assertSame([11, 14], array_column($result['results'], 'id'));
        self::assertCount(1, $source->discoverTvRequests);
    }

    public function testSearchDoesNotApplyRussianTitleFilter(): void
    {
        $source = new StubContentSource();
        $source->searchMovieResponses[1] = [
            'page' => 1,
            'results' => [['id' => 31, 'title' => '千と千尋の神隠し']],
            'total_pages' => 1,
            'total_results' => 1,
        ];
        $service = new SearchService($source, new SearchRepository(null));

        $result = $service->search('千と千尋', [
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
        ]);

        self::assertSame('千と千尋の神隠し', $result['results'][0]['title']);
    }

    public function testSearchUsesTmdbEvenWhenPostgresHasLocalResults(): void
    {
        $source = new StubContentSource();
        $mediaRepository = $this->createMock(MovieRepository::class);
        $mediaRepository->expects(self::never())->method('searchMedia');
        $mediaRepository->method('getCachedResponse')->willReturn(null);
        $mediaRepository->expects(self::once())->method('saveMovieSummaries');
        $mediaRepository->method('saveCachedResponse');
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        $result = $service->search('matrix', [
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
        ]);

        self::assertSame('Result for matrix', $result['results'][0]['title']);
        self::assertCount(1, $source->searchMovieRequests);
    }

    public function testAllSearchMergesMoviesTvAndPeopleWithoutPersistingPeople(): void
    {
        $source = new StubContentSource();
        $source->searchMultiResponses[1] = [
            'page' => 1,
            'results' => [
                ['id' => 1, 'media_type' => 'movie', 'title' => 'Movie'],
                ['id' => 2, 'media_type' => 'tv', 'name' => 'Show'],
                ['id' => 3, 'media_type' => 'person', 'name' => 'Actor'],
            ],
            'total_pages' => 1,
            'total_results' => 3,
        ];
        $source->searchPeopleResponses[1] = ['page' => 1, 'results' => [['id' => 3, 'name' => 'Actor']], 'total_pages' => 1, 'total_results' => 1];
        $mediaRepository = $this->createMock(MovieRepository::class);
        $mediaRepository->method('getCachedResponse')->willReturn(null);
        $mediaRepository->expects(self::never())->method('saveMovieSummaries');
        $mediaRepository->expects(self::never())->method('saveTvSummaries');
        $mediaRepository->method('saveCachedResponse');
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        $result = $service->search('actor', [
            'type' => 'all',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
        ]);

        self::assertSame(['movie', 'tv', 'person'], array_column($result['results'], 'media_type'));
        self::assertCount(1, $source->searchMultiRequests);
    }

    public function testPersonSearchUsesPersonEndpointAndMarksPersonType(): void
    {
        $source = new StubContentSource();
        $mediaRepository = $this->createMock(MovieRepository::class);
        $mediaRepository->method('getCachedResponse')->willReturn(null);
        $mediaRepository->method('saveCachedResponse');
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        $result = $service->search('actor', [
            'type' => 'person',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
        ]);

        self::assertSame('actor', $source->searchPeopleRequests[0]['query']);
        self::assertSame('person', $result['results'][0]['media_type']);
        self::assertSame('Person for actor', $result['results'][0]['name']);
    }

    public function testAllSearchAppliesYearAndRatingCriteria(): void
    {
        $source = new StubContentSource();
        $source->searchMultiResponses[1] = [
            'page' => 1,
            'results' => [
                ['id' => 1, 'media_type' => 'movie', 'title' => 'Matching', 'release_date' => '2020-05-01', 'vote_average' => 8],
                ['id' => 2, 'media_type' => 'movie', 'title' => 'Wrong year', 'release_date' => '2019-01-01', 'vote_average' => 9],
                ['id' => 3, 'media_type' => 'tv', 'name' => 'Low rating', 'first_air_date' => '2020-01-01', 'vote_average' => 5],
                ['id' => 4, 'media_type' => 'person', 'name' => 'Actor'],
            ],
            'total_pages' => 1,
            'total_results' => 4,
        ];
        $service = new SearchService($source, new SearchRepository(null));

        $result = $service->search('actor', [
            'type' => 'all',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
            'year' => 2020,
            'min_rating' => 7,
        ]);

        self::assertSame(['movie', 'person'], array_column($result['results'], 'media_type'));
    }

    public function testSearchPassesTypeQueryFiltersAndPageToTmdb(): void
    {
        $source = new StubContentSource();
        $mediaRepository = $this->createMock(MovieRepository::class);
        $mediaRepository->expects(self::never())->method('searchMedia');
        $mediaRepository->method('getCachedResponse')->willReturn(null);
        $mediaRepository->method('saveCachedResponse');
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        $service->search('matrix', [
            'type' => 'tv',
            'page' => 2,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
            'year' => 2020,
            'region' => 'RU',
        ]);

        self::assertSame('matrix', $source->searchTvRequests[0]['query']);
        self::assertSame(2, $source->searchTvRequests[0]['params']['page']);
        self::assertSame(2020, $source->searchTvRequests[0]['params']['first_air_date_year']);
        self::assertSame('RU', $source->searchTvRequests[0]['params']['region']);
    }

    public function testSearchPaginatesAcrossTmdbPagesForLargePerPage(): void
    {
        $source = new StubContentSource();
        $source->searchMovieResponses = [
            2 => [
                'page' => 2,
                'results' => array_map(
                    static fn (int $id): array => ['id' => $id, 'title' => 'Movie ' . $id],
                    range(21, 40),
                ),
                'total_pages' => 3,
                'total_results' => 60,
            ],
            3 => [
                'page' => 3,
                'results' => array_map(
                    static fn (int $id): array => ['id' => $id, 'title' => 'Movie ' . $id],
                    range(41, 60),
                ),
                'total_pages' => 3,
                'total_results' => 60,
            ],
        ];
        $mediaRepository = $this->createMock(MovieRepository::class);
        $mediaRepository->method('getCachedResponse')->willReturn(null);
        $mediaRepository->method('saveCachedResponse');
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        $result = $service->search('matrix', [
            'type' => 'movie',
            'page' => 2,
            'per_page' => 25,
            'sort_by' => 'popularity.desc',
        ]);

        self::assertSame(2, $result['page']);
        self::assertCount(25, $result['results']);
        self::assertSame(26, $result['results'][0]['id']);
        self::assertSame(50, $result['results'][24]['id']);
        self::assertSame([2, 3], array_column(array_column($source->searchMovieRequests, 'params'), 'page'));
    }

    public function testSearchFallsBackToTmdbWhenPostgresIsUnavailable(): void
    {
        $source = new StubContentSource();
        $service = new SearchService($source, new SearchRepository(null));

        $result = $service->search('matrix', [
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
        ]);

        self::assertSame('Result for matrix', $result['results'][0]['title']);
        self::assertCount(1, $source->searchMovieRequests);
    }

    public function testSearchCacheKeysDoNotMixQueriesTypesOrPages(): void
    {
        $source = new StubContentSource();
        $mediaRepository = $this->createMock(MovieRepository::class);
        $cacheKeys = [];
        $mediaRepository->expects(self::exactly(4))
            ->method('getCachedResponse')
            ->willReturnCallback(static function (string $key) use (&$cacheKeys): ?array {
                $cacheKeys[] = $key;

                return null;
            });
        $mediaRepository->expects(self::exactly(4))->method('saveCachedResponse');
        $service = new SearchService($source, new SearchRepository($mediaRepository), $mediaRepository);

        foreach (
            [
                ['q' => 'matrix', 'type' => 'movie', 'page' => 1],
                ['q' => 'dune', 'type' => 'movie', 'page' => 1],
                ['q' => 'matrix', 'type' => 'tv', 'page' => 1],
                ['q' => 'matrix', 'type' => 'movie', 'page' => 2],
            ] as $request
        ) {
            $criteria = [
                'type' => $request['type'],
                'page' => $request['page'],
                'per_page' => 20,
                'sort_by' => 'popularity.desc',
            ];
            $service->search($request['q'], $criteria);
        }

        self::assertCount(4, array_unique($cacheKeys));
        foreach ($cacheKeys as $cacheKey) {
            self::assertStringStartsWith('cache:search-tmdb-page-cap-v2:', $cacheKey);
        }
    }

    public function testMovieYearSortIsMappedToTmdbReleaseDateSort(): void
    {
        $source = new StubContentSource();
        $service = new SearchService($source, new SearchRepository(null));

        $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'year.desc',
        ]);

        self::assertSame('primary_release_date.desc', $source->lastDiscoverMovieParams['sort_by']);
    }

    public function testTvYearSortIsMappedToTmdbFirstAirDateSort(): void
    {
        $source = new StubContentSource();
        $service = new SearchService($source, new SearchRepository(null));

        $service->discover([
            'type' => 'tv',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'year.asc',
        ]);

        self::assertSame('first_air_date.asc', $source->lastDiscoverTvParams['sort_by']);
    }

    public function testNonDateSortIsPassedThroughToTmdb(): void
    {
        $source = new StubContentSource();
        $service = new SearchService($source, new SearchRepository(null));

        $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'vote_average.desc',
        ]);

        self::assertSame('vote_average.desc', $source->lastDiscoverMovieParams['sort_by']);
    }

    public function testExcludedGenresUseTmdbWithoutGenresParameter(): void
    {
        $source = new StubContentSource();
        $service = new SearchService($source, new SearchRepository(null));

        $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
            'genre_ids' => [28, 12],
            'exclude_genre_ids' => [27, 10749],
        ]);

        self::assertSame('28,12', $source->lastDiscoverMovieParams['with_genres']);
        self::assertSame('27,10749', $source->lastDiscoverMovieParams['without_genres']);
    }

    public function testMovieExtendedFiltersUseMovieDateAndTmdbFilterNames(): void
    {
        $source = new StubContentSource();
        $service = new SearchService($source, new SearchRepository(null));

        $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
            'date_from' => '2026-01-01',
            'date_to' => '2026-08-23',
            'vote_count.gte' => 200,
            'language' => 'en',
            'country' => 'US',
            'watch_region' => 'RU',
            'with_watch_providers' => [8, 119],
            'with_watch_monetization_types' => ['flatrate', 'free'],
        ]);

        self::assertSame('2026-01-01', $source->lastDiscoverMovieParams['primary_release_date.gte']);
        self::assertSame('2026-08-23', $source->lastDiscoverMovieParams['primary_release_date.lte']);
        self::assertSame(200, $source->lastDiscoverMovieParams['vote_count.gte']);
        self::assertSame('en', $source->lastDiscoverMovieParams['with_original_language']);
        self::assertSame('US', $source->lastDiscoverMovieParams['with_origin_country']);
        self::assertSame('RU', $source->lastDiscoverMovieParams['watch_region']);
        self::assertSame('8|119', $source->lastDiscoverMovieParams['with_watch_providers']);
        self::assertSame('flatrate|free', $source->lastDiscoverMovieParams['with_watch_monetization_types']);
    }

    public function testRussianReleaseFiltersUseReleaseDateAndTypes(): void
    {
        $source = new StubContentSource();
        $service = new SearchService($source, new SearchRepository(null));

        $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'release_date.desc',
            'region' => 'RU',
            'release_date_from' => '2026-11-23',
            'release_date_to' => '2026-12-23',
            'with_release_type' => ['2', '3'],
        ]);

        self::assertSame('release_date.desc', $source->lastDiscoverMovieParams['sort_by']);
        self::assertSame('RU', $source->lastDiscoverMovieParams['region']);
        self::assertSame('2026-11-23', $source->lastDiscoverMovieParams['release_date.gte']);
        self::assertSame('2026-12-23', $source->lastDiscoverMovieParams['release_date.lte']);
        self::assertSame('2|3', $source->lastDiscoverMovieParams['with_release_type']);
    }

    public function testTvExtendedFiltersUseFirstAirDate(): void
    {
        $source = new StubContentSource();
        $service = new SearchService($source, new SearchRepository(null));

        $service->discover([
            'type' => 'tv',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
            'date_from' => '2025-01-01',
            'date_to' => '2025-12-31',
        ]);

        self::assertSame('2025-01-01', $source->lastDiscoverTvParams['first_air_date.gte']);
        self::assertSame('2025-12-31', $source->lastDiscoverTvParams['first_air_date.lte']);
    }

    public function testYearRangeUsesCalendarBoundariesForMovieAndTv(): void
    {
        $source = new StubContentSource();
        $service = new SearchService($source, new SearchRepository(null));

        $service->discover([
            'type' => 'movie',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
            'year_from' => 2020,
            'year_to' => 2022,
        ]);

        self::assertSame('2020-01-01', $source->lastDiscoverMovieParams['primary_release_date.gte']);
        self::assertSame('2022-12-31', $source->lastDiscoverMovieParams['primary_release_date.lte']);

        $service->discover([
            'type' => 'tv',
            'page' => 1,
            'per_page' => 20,
            'sort_by' => 'popularity.desc',
            'year_from' => 2020,
            'year_to' => 2022,
        ]);

        self::assertSame('2020-01-01', $source->lastDiscoverTvParams['first_air_date.gte']);
        self::assertSame('2022-12-31', $source->lastDiscoverTvParams['first_air_date.lte']);
    }
}
