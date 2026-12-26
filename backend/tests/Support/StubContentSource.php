<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Service\ContentSourceInterface;

/**
 * Мок-реализация ContentSourceInterface для unit-тестов.
 *
 * Возвращает предопределённые данные без обращения к внешним API.
 */
final class StubContentSource implements ContentSourceInterface
{
    /** @var array<string, mixed> */
    public array $lastDiscoverMovieParams = [];

    /** @var array<string, mixed> */
    public array $lastDiscoverTvParams = [];

    /** @var list<array<string, mixed>> */
    public array $discoverMovieRequests = [];

    /** @var array<int, array<string, mixed>> */
    public array $discoverMovieResponses = [];

    /** @var list<array<string, mixed>> */
    public array $discoverTvRequests = [];

    /** @var array<int, array<string, mixed>> */
    public array $discoverTvResponses = [];

    /** @var list<array{query: string, params: array<string, mixed>}> */
    public array $searchMovieRequests = [];

    /** @var array<int, array<string, mixed>> */
    public array $searchMovieResponses = [];

    /** @var list<array{query: string, params: array<string, mixed>}> */
    public array $searchTvRequests = [];

    /** @var array<int, array<string, mixed>> */
    public array $searchTvResponses = [];

    /** @var list<array{query: string, params: array<string, mixed>}> */
    public array $searchMultiRequests = [];

    /** @var array<int, array<string, mixed>> */
    public array $searchMultiResponses = [];

    /** @var list<array{query: string, params: array<string, mixed>}> */
    public array $searchPeopleRequests = [];

    /** @var array<int, array<string, mixed>> */
    public array $searchPeopleResponses = [];

    /** @var list<int> */
    public array $movieDetailsRequests = [];

    /** @var list<int> */
    public array $movieCollectionRequests = [];

    /** @var list<int> */
    public array $personRequests = [];

    /** @var array<int, array<string, mixed>> */
    public array $personResponses = [];

    // ── Movies ──────────────────────────────────────────────

    public function getPopularMovies(): array
    {
        return $this->listResponse([['id' => 1, 'title' => 'Popular Movie']]);
    }

    public function getTopRatedMovies(): array
    {
        return $this->listResponse([['id' => 7, 'title' => 'Top Rated Movie']]);
    }

    public function getTrendingMoviesDay(): array
    {
        return $this->listResponse([['id' => 2, 'title' => 'Trending Movie']]);
    }

    public function getTrendingMoviesWeek(): array
    {
        return $this->listResponse([['id' => 8, 'title' => 'Weekly Trending Movie']]);
    }

    public function getNowPlayingMovies(): array
    {
        return $this->listResponse([['id' => 3, 'title' => 'Now Playing Movie']]);
    }

    public function getUpcomingMovies(): array
    {
        return $this->listResponse([['id' => 4, 'title' => 'Upcoming Movie']]);
    }

    public function getMovieGenres(): array
    {
        return ['genres' => [['id' => 28, 'name' => 'Action']]];
    }

    public function discoverMovies(array $params = []): array
    {
        $this->lastDiscoverMovieParams = $params;
        $this->discoverMovieRequests[] = $params;

        $page = (int) ($params['page'] ?? 1);

        return $this->discoverMovieResponses[$page] ?? [
            'page' => $page,
            'results' => [['id' => 5, 'title' => 'Discovered Movie']],
            'total_pages' => 1,
            'total_results' => 1,
        ];
    }

    public function getMovie(int $id): array
    {
        $this->movieDetailsRequests[] = $id;

        return [
            'id' => $id,
            'title' => 'Movie ' . $id,
            'genres' => [['id' => 28, 'name' => 'Action']],
            'runtime' => 120,
            'credits' => ['cast' => [], 'crew' => []],
            'videos' => ['results' => []],
            'images' => ['backdrops' => [], 'posters' => [], 'logos' => []],
            'recommendations' => ['results' => []],
            'release_dates' => ['results' => []],
            'watch/providers' => ['results' => []],
            'alternative_titles' => ['titles' => [
                ['iso_3166_1' => 'US', 'title' => 'Movie ' . $id . ' English Title'],
            ]],
            'translations' => ['translations' => [
                ['iso_639_1' => 'en', 'data' => ['title' => 'Movie ' . $id . ' English Translation']],
            ]],
        ];
    }

    public function getMovieCollection(int $id): array
    {
        $this->movieCollectionRequests[] = $id;

        return [
            'id' => $id,
            'name' => 'Collection ' . $id,
            'parts' => [
                ['id' => 42, 'title' => 'Movie 42'],
                ['id' => 43, 'title' => 'Movie 43'],
            ],
        ];
    }

    public function search(string $query, array $params = []): array
    {
        $this->searchMovieRequests[] = ['query' => $query, 'params' => $params];
        $page = (int) ($params['page'] ?? 1);

        return $this->searchMovieResponses[$page] ?? [
            'page' => $page,
            'results' => [['id' => 6, 'title' => 'Result for ' . $query]],
            'total_pages' => 1,
            'total_results' => 1,
        ];
    }

    public function searchMulti(string $query, array $params = []): array
    {
        $this->searchMultiRequests[] = ['query' => $query, 'params' => $params];
        $page = (int) ($params['page'] ?? 1);

        return $this->searchMultiResponses[$page] ?? [
            'page' => $page,
            'results' => [
                ['id' => 20, 'media_type' => 'movie', 'title' => 'Multi Movie'],
                ['id' => 21, 'media_type' => 'tv', 'name' => 'Multi TV'],
                ['id' => 22, 'media_type' => 'person', 'name' => 'Multi Person'],
            ],
            'total_pages' => 1,
            'total_results' => 3,
        ];
    }

    public function searchPeople(string $query, array $params = []): array
    {
        $this->searchPeopleRequests[] = ['query' => $query, 'params' => $params];
        $page = (int) ($params['page'] ?? 1);

        return $this->searchPeopleResponses[$page] ?? [
            'page' => $page,
            'results' => [['id' => 23, 'media_type' => 'person', 'name' => 'Person for ' . $query]],
            'total_pages' => 1,
            'total_results' => 1,
        ];
    }

    public function getPerson(int $id): array
    {
        $this->personRequests[] = $id;

        if (isset($this->personResponses[$id])) {
            return $this->personResponses[$id];
        }

        return $this->defaultPersonResponse($id);
    }

    private function defaultPersonResponse(int $id): array
    {
        return [
            'id' => $id,
            'name' => 'Person ' . $id,
            'biography' => 'Biography for person ' . $id,
            'birthday' => '1970-01-02',
            'deathday' => null,
            'place_of_birth' => 'Moscow, Russia',
            'profile_path' => '/person_' . $id . '.jpg',
            'known_for_department' => 'Acting',
            'also_known_as' => ['Alias One', '', 'Alias Two'],
            'external_ids' => ['imdb_id' => 'nm' . $id, 'twitter_id' => '', 'instagram_id' => 'person'],
            'combined_credits' => [
                'cast' => [
                    [
                        'id' => 101,
                        'media_type' => 'movie',
                        'title' => 'Older Film',
                        'release_date' => '1990-05-01',
                        'poster_path' => '/older.jpg',
                        'vote_average' => 7.5,
                        'popularity' => 10.0,
                        'character' => 'Hero',
                    ],
                    [
                        'id' => 102,
                        'media_type' => 'tv',
                        'name' => 'New Show',
                        'first_air_date' => '2020-01-01',
                        'poster_path' => '/new.jpg',
                        'vote_average' => 8.0,
                        'popularity' => 5.0,
                        'character' => 'Lead',
                    ],
                    [
                        'id' => 101,
                        'media_type' => 'movie',
                        'title' => 'Older Film',
                        'release_date' => '1990-05-01',
                        'character' => 'Duplicate role',
                    ],
                    [
                        'id' => 103,
                        'media_type' => 'person',
                        'name' => 'Not Media',
                    ],
                    [
                        'id' => 104,
                        'media_type' => 'movie',
                        'title' => '',
                    ],
                ],
                'crew' => [
                    [
                        'id' => 201,
                        'media_type' => 'movie',
                        'title' => 'Directed Film',
                        'release_date' => '2019-02-01',
                        'poster_path' => '/directed.jpg',
                        'vote_average' => 7.0,
                        'popularity' => 2.0,
                        'job' => 'Director',
                        'department' => 'Directing',
                    ],
                    [
                        'id' => 201,
                        'media_type' => 'movie',
                        'title' => 'Directed Film',
                        'release_date' => '2019-02-01',
                        'job' => 'Writer',
                        'department' => 'Writing',
                    ],
                    [
                        'id' => 202,
                        'media_type' => 'movie',
                        'title' => 'Produced Film',
                        'release_date' => '2021-03-01',
                        'vote_average' => 6.0,
                        'popularity' => 1.0,
                        'job' => 'Producer',
                        'department' => 'Production',
                    ],
                    [
                        'id' => 203,
                        'media_type' => 'tv',
                        'name' => 'Crew Show',
                        'first_air_date' => '2018-04-01',
                        'job' => 'Writer',
                        'department' => 'Writing',
                    ],
                    [
                        'id' => 204,
                        'media_type' => 'movie',
                        'title' => 'No Job Film',
                        'release_date' => '2017-01-01',
                    ],
                ],
            ],
        ];
    }

    // ── TV Shows ────────────────────────────────────────────

    public function getTrendingTvDay(): array
    {
        return $this->listResponse([['id' => 10, 'name' => 'Trending TV']]);
    }

    public function getTrendingTvWeek(): array
    {
        return $this->listResponse([['id' => 16, 'name' => 'Weekly Trending TV']]);
    }

    public function getPopularTv(): array
    {
        return $this->listResponse([['id' => 11, 'name' => 'Popular TV']]);
    }

    public function getTopRatedTv(): array
    {
        return $this->listResponse([['id' => 17, 'name' => 'Top Rated TV']]);
    }

    public function getOnTheAirTv(): array
    {
        return $this->listResponse([['id' => 12, 'name' => 'On The Air TV']]);
    }

    public function getAiringTodayTv(): array
    {
        return $this->listResponse([['id' => 13, 'name' => 'Airing Today TV']]);
    }

    public function getTvGenres(): array
    {
        return ['genres' => [['id' => 18, 'name' => 'Drama']]];
    }

    public function getTv(int $id): array
    {
        return [
            'id' => $id,
            'name' => 'TV Show ' . $id,
            'genres' => [['id' => 18, 'name' => 'Drama']],
            'episode_run_time' => [45],
            'number_of_seasons' => 5,
            'number_of_episodes' => 50,
            'credits' => ['cast' => [], 'crew' => []],
            'videos' => ['results' => []],
            'images' => ['backdrops' => [], 'posters' => [], 'logos' => []],
            'recommendations' => ['results' => []],
            'watch/providers' => ['results' => []],
            'alternative_titles' => ['results' => []],
            'translations' => ['translations' => []],
            'content_ratings' => ['results' => []],
        ];
    }

    public function getTvSeason(int $seriesId, int $seasonNumber): array
    {
        return [
            'id' => 12345,
            'season_number' => $seasonNumber,
            'name' => 'Season ' . $seasonNumber,
            'episodes' => [
                ['episode_number' => 1, 'name' => 'Episode 1'],
            ],
        ];
    }

    public function searchTv(string $query, array $params = []): array
    {
        $this->searchTvRequests[] = ['query' => $query, 'params' => $params];
        $page = (int) ($params['page'] ?? 1);

        return $this->searchTvResponses[$page] ?? [
            'page' => $page,
            'results' => [['id' => 14, 'name' => 'TV Result for ' . $query]],
            'total_pages' => 1,
            'total_results' => 1,
        ];
    }

    public function discoverTv(array $params = []): array
    {
        $this->lastDiscoverTvParams = $params;
        $this->discoverTvRequests[] = $params;
        $page = (int) ($params['page'] ?? 1);

        return $this->discoverTvResponses[$page] ?? $this->listResponse([['id' => 15, 'name' => 'Discovered TV']]);
    }

    // ── Helper ──────────────────────────────────────────────

    private function listResponse(array $results): array
    {
        return [
            'page' => 1,
            'results' => $results,
            'total_pages' => 1,
            'total_results' => count($results),
        ];
    }
}
