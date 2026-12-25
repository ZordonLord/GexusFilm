<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

class MovieRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function getCachedResponse(string $cacheKey): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT response FROM api_cache WHERE cache_key = :cache_key AND expires_at > NOW()'
        );
        $statement->execute(['cache_key' => $cacheKey]);

        $response = $statement->fetchColumn();

        return $response ? json_decode($response, true) : null;
    }

    public function saveCachedResponse(string $cacheKey, array $response, int $ttlMinutes): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO api_cache (cache_key, response, expires_at)
             VALUES (:cache_key, CAST(:response AS jsonb), NOW() + (CAST(:ttl_minutes AS integer) * INTERVAL \'1 minute\'))
             ON CONFLICT (cache_key)
             DO UPDATE SET
                response = EXCLUDED.response,
                expires_at = EXCLUDED.expires_at,
                updated_at = NOW()'
        );

        $statement->execute([
            'cache_key' => $cacheKey,
            'response' => json_encode($response, JSON_UNESCAPED_UNICODE),
            'ttl_minutes' => $ttlMinutes,
        ]);
    }

    // ── Movie details ────────────────────────────────────────

    public function getMovieDetails(int $tmdbId): ?array
    {
        return $this->getMediaDetailsPayload($tmdbId, 'movie');
    }

    /** @return array<string, mixed>|null */
    public function saveMovieSummary(array $movie): ?array
    {
        if (!isset($movie['id'])) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO movies (
                tmdb_id, media_type, title, original_title, overview, poster_path, backdrop_path,
                release_date, vote_average, popularity, genre_ids
             )
             VALUES (
                :tmdb_id, :media_type, :title, :original_title, :overview, :poster_path, :backdrop_path,
                :release_date, :vote_average, :popularity, CAST(:genre_ids AS jsonb)
             )
             ON CONFLICT (tmdb_id, media_type)
             DO UPDATE SET
                title = EXCLUDED.title,
                original_title = EXCLUDED.original_title,
                overview = EXCLUDED.overview,
                poster_path = EXCLUDED.poster_path,
                backdrop_path = EXCLUDED.backdrop_path,
                release_date = EXCLUDED.release_date,
                vote_average = EXCLUDED.vote_average,
                popularity = EXCLUDED.popularity,
                genre_ids = EXCLUDED.genre_ids,
                updated_at = NOW()
             RETURNING id'
        );

        $statement->execute($this->movieSummaryParams($movie));

        return $this->getMediaRecordById((int) $statement->fetchColumn());
    }

    /** @return array<string, mixed>|null */
    public function saveMovieDetails(array $movie): ?array
    {
        if (!isset($movie['id'])) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO movies (
                tmdb_id, media_type, title, original_title, overview, poster_path, backdrop_path,
                release_date, runtime, vote_average, popularity, genres, tmdb_payload
             )
             VALUES (
                :tmdb_id, :media_type, :title, :original_title, :overview, :poster_path, :backdrop_path,
                :release_date, :runtime, :vote_average, :popularity, CAST(:genres AS jsonb), \'{}\'::jsonb
             )
             ON CONFLICT (tmdb_id, media_type)
             DO UPDATE SET
                title = EXCLUDED.title,
                original_title = EXCLUDED.original_title,
                overview = EXCLUDED.overview,
                poster_path = EXCLUDED.poster_path,
                backdrop_path = EXCLUDED.backdrop_path,
                release_date = EXCLUDED.release_date,
                runtime = EXCLUDED.runtime,
                vote_average = EXCLUDED.vote_average,
                popularity = EXCLUDED.popularity,
                genres = EXCLUDED.genres,
                updated_at = NOW()
             RETURNING id'
        );

        $this->pdo->beginTransaction();

        try {
            $statement->execute($this->movieDetailsParams($movie));
            $id = (int) $statement->fetchColumn();
            $this->saveMediaDetailsPayload((int) $movie['id'], 'movie', $movie);
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }

        return $this->getMediaRecordById($id);
    }

    /** @return list<array<string, mixed>> */
    public function saveMovieSummaries(array $movies): array
    {
        $saved = [];

        foreach ($movies as $movie) {
            $record = $this->saveMovieSummary($movie);

            if ($record !== null) {
                $saved[] = $record;
            }
        }

        return $saved;
    }

    // ── TV details ───────────────────────────────────────────

    public function getTvDetails(int $tmdbId): ?array
    {
        return $this->getMediaDetailsPayload($tmdbId, 'tv');
    }

    /** @return array<string, mixed>|null */
    public function saveTvSummary(array $tv): ?array
    {
        if (!isset($tv['id'])) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO movies (
                tmdb_id, media_type, title, original_title, overview, poster_path, backdrop_path,
                release_date, vote_average, popularity, genre_ids
             )
             VALUES (
                :tmdb_id, :media_type, :title, :original_title, :overview, :poster_path, :backdrop_path,
                :release_date, :vote_average, :popularity, CAST(:genre_ids AS jsonb)
             )
             ON CONFLICT (tmdb_id, media_type)
             DO UPDATE SET
                title = EXCLUDED.title,
                original_title = EXCLUDED.original_title,
                overview = EXCLUDED.overview,
                poster_path = EXCLUDED.poster_path,
                backdrop_path = EXCLUDED.backdrop_path,
                release_date = EXCLUDED.release_date,
                vote_average = EXCLUDED.vote_average,
                popularity = EXCLUDED.popularity,
                genre_ids = EXCLUDED.genre_ids,
                updated_at = NOW()
             RETURNING id'
        );

        $statement->execute($this->tvSummaryParams($tv));

        return $this->getMediaRecordById((int) $statement->fetchColumn());
    }

    /** @return array<string, mixed>|null */
    public function saveTvDetails(array $tv): ?array
    {
        if (!isset($tv['id'])) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO movies (
                tmdb_id, media_type, title, original_title, overview, poster_path, backdrop_path,
                release_date, runtime, vote_average, popularity, genres, tmdb_payload
             )
             VALUES (
                :tmdb_id, :media_type, :title, :original_title, :overview, :poster_path, :backdrop_path,
                :release_date, :runtime, :vote_average, :popularity, CAST(:genres AS jsonb), \'{}\'::jsonb
             )
             ON CONFLICT (tmdb_id, media_type)
             DO UPDATE SET
                title = EXCLUDED.title,
                original_title = EXCLUDED.original_title,
                overview = EXCLUDED.overview,
                poster_path = EXCLUDED.poster_path,
                backdrop_path = EXCLUDED.backdrop_path,
                release_date = EXCLUDED.release_date,
                runtime = EXCLUDED.runtime,
                vote_average = EXCLUDED.vote_average,
                popularity = EXCLUDED.popularity,
                genres = EXCLUDED.genres,
                updated_at = NOW()
             RETURNING id'
        );

        $this->pdo->beginTransaction();

        try {
            $statement->execute($this->tvDetailsParams($tv));
            $id = (int) $statement->fetchColumn();
            $this->saveMediaDetailsPayload((int) $tv['id'], 'tv', $tv);
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }

        return $this->getMediaRecordById($id);
    }

    /** @return list<array<string, mixed>> */
    public function saveTvSummaries(array $tvShows): array
    {
        $saved = [];

        foreach ($tvShows as $tv) {
            $record = $this->saveTvSummary($tv);

            if ($record !== null) {
                $saved[] = $record;
            }
        }

        return $saved;
    }

    /**
     * Ищет сохранённые записи медиа. Сортировка выбирается только из allowlist.
     *
     * @param array<string, mixed> $criteria
     * @return array{page: int, results: list<array<string, mixed>>, total_pages: int, total_results: int}
     */
    public function searchMedia(string $query, array $criteria): array
    {
        return $this->queryMedia($query, $criteria);
    }

    /**
     * Выполняет discover по сохранённому каталогу.
     *
     * @param array<string, mixed> $criteria
     * @return array{page: int, results: list<array<string, mixed>>, total_pages: int, total_results: int}
     */
    public function discoverMedia(array $criteria): array
    {
        return $this->queryMedia(null, $criteria);
    }

    /**
     * Возвращает записи для полной переиндексации в стабильном порядке.
     *
     * @return list<array<string, mixed>>
     */
    public function getMediaRecordsBatch(int $afterId = 0, int $limit = 100): array
    {
        $limit = min(500, max(1, $limit));
        $statement = $this->pdo->prepare(
            'SELECT
                id,
                \'tmdb\' AS source,
                tmdb_id AS source_id,
                media_type,
                title,
                original_title,
                overview,
                poster_path,
                backdrop_path,
                release_date,
                vote_average,
                popularity,
                genre_ids,
                genres
             FROM movies
             WHERE id > :after_id
             ORDER BY id ASC
             LIMIT :limit'
        );
        $statement->bindValue(':after_id', $afterId, PDO::PARAM_INT);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return array_map(
            fn (array $record): array => $this->decodeMediaRecord($record),
            $statement->fetchAll(),
        );
    }

    // ── Private helpers ──────────────────────────────────────

    private function movieSummaryParams(array $movie): array
    {
        $params = $this->movieBaseParams($movie);
        $params['genre_ids'] = json_encode($movie['genre_ids'] ?? [], JSON_UNESCAPED_UNICODE);

        return $params;
    }

    private function movieDetailsParams(array $movie): array
    {
        $params = $this->movieBaseParams($movie);
        $params['runtime'] = $movie['runtime'] ?? null;
        $params['genres'] = json_encode($movie['genres'] ?? [], JSON_UNESCAPED_UNICODE);

        return $params;
    }

    private function movieBaseParams(array $movie): array
    {
        $releaseDate = $movie['release_date'] ?? null;

        if ($releaseDate === '') {
            $releaseDate = null;
        }

        return [
            'tmdb_id' => (int) $movie['id'],
            'media_type' => 'movie',
            'title' => $movie['title'] ?? null,
            'original_title' => $movie['original_title'] ?? null,
            'overview' => $movie['overview'] ?? null,
            'poster_path' => $movie['poster_path'] ?? null,
            'backdrop_path' => $movie['backdrop_path'] ?? null,
            'release_date' => $releaseDate,
            'vote_average' => $movie['vote_average'] ?? null,
            'popularity' => $movie['popularity'] ?? null,
        ];
    }

    private function tvSummaryParams(array $tv): array
    {
        $params = $this->tvBaseParams($tv);
        $params['genre_ids'] = json_encode($tv['genre_ids'] ?? [], JSON_UNESCAPED_UNICODE);

        return $params;
    }

    private function tvDetailsParams(array $tv): array
    {
        $params = $this->tvBaseParams($tv);
        $params['runtime'] = $tv['episode_run_time'][0] ?? null;
        $params['genres'] = json_encode($tv['genres'] ?? [], JSON_UNESCAPED_UNICODE);

        return $params;
    }

    private function tvBaseParams(array $tv): array
    {
        $firstAirDate = $tv['first_air_date'] ?? null;

        if ($firstAirDate === '') {
            $firstAirDate = null;
        }

        return [
            'tmdb_id' => (int) $tv['id'],
            'media_type' => 'tv',
            'title' => $tv['name'] ?? null,
            'original_title' => $tv['original_name'] ?? null,
            'overview' => $tv['overview'] ?? null,
            'poster_path' => $tv['poster_path'] ?? null,
            'backdrop_path' => $tv['backdrop_path'] ?? null,
            'release_date' => $firstAirDate,
            'vote_average' => $tv['vote_average'] ?? null,
            'popularity' => $tv['popularity'] ?? null,
        ];
    }

    /** @return array<string, mixed>|null */
    private function getMediaDetailsPayload(int $tmdbId, string $mediaType): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT tmdb_payload FROM media_details
             WHERE tmdb_id = :tmdb_id AND media_type = :media_type'
        );
        $statement->execute(['tmdb_id' => $tmdbId, 'media_type' => $mediaType]);

        $payload = $statement->fetchColumn();

        return $payload ? json_decode($payload, true) : null;
    }

    /** @param array<string, mixed> $payload */
    private function saveMediaDetailsPayload(int $tmdbId, string $mediaType, array $payload): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO media_details (tmdb_id, media_type, tmdb_payload, cached_at, updated_at)
             VALUES (:tmdb_id, :media_type, CAST(:tmdb_payload AS jsonb), NOW(), NOW())
             ON CONFLICT (tmdb_id, media_type)
             DO UPDATE SET
                tmdb_payload = EXCLUDED.tmdb_payload,
                cached_at = NOW(),
                updated_at = NOW()'
        );

        $statement->execute([
            'tmdb_id' => $tmdbId,
            'media_type' => $mediaType,
            'tmdb_payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /** @return array<string, mixed>|null */
    private function getMediaRecordById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT
                id,
                \'tmdb\' AS source,
                tmdb_id AS source_id,
                media_type,
                title,
                original_title,
                overview,
                poster_path,
                backdrop_path,
                release_date,
                vote_average,
                popularity,
                genre_ids,
                genres
             FROM movies
             WHERE id = :id'
        );
        $statement->execute(['id' => $id]);
        $record = $statement->fetch();

        return $record === false ? null : $this->decodeMediaRecord($record);
    }

    /** @param array<string, mixed> $record @return array<string, mixed> */
    private function decodeMediaRecord(array $record): array
    {
        foreach (['genre_ids', 'genres'] as $field) {
            if (is_string($record[$field] ?? null)) {
                $record[$field] = json_decode($record[$field], true) ?? [];
            }
        }

        return $record;
    }

    /**
     * @param string|null $query
     * @param array<string, mixed> $criteria
     * @return array{page: int, results: list<array<string, mixed>>, total_pages: int, total_results: int}
     */
    private function queryMedia(?string $query, array $criteria): array
    {
        $where = ['media_type = :media_type'];
        $params = ['media_type' => $criteria['type']];

        if ($query !== null) {
            $where[] = '(title ILIKE :query_title OR original_title ILIKE :query_original)';
            $params['query_title'] = '%' . $query . '%';
            $params['query_original'] = '%' . $query . '%';
        }

        if (isset($criteria['genre_ids'])) {
            $where[] = "genre_ids @> CAST(:genre_ids AS jsonb)";
            $params['genre_ids'] = json_encode($criteria['genre_ids'], JSON_THROW_ON_ERROR);
        } elseif (isset($criteria['genre_id'])) {
            $where[] = "genre_ids @> CAST(:genre_ids AS jsonb)";
            $params['genre_ids'] = json_encode([(int) $criteria['genre_id']], JSON_THROW_ON_ERROR);
        }

        if (isset($criteria['exclude_genre_ids'])) {
            $excludedConditions = [];
            foreach ($criteria['exclude_genre_ids'] as $index => $genreId) {
                $parameter = 'exclude_genre_id_' . $index;
                $excludedConditions[] = "genre_ids @> CAST(:$parameter AS jsonb)";
                $params[$parameter] = json_encode([(int) $genreId], JSON_THROW_ON_ERROR);
            }
            $where[] = 'NOT (' . implode(' OR ', $excludedConditions) . ')';
        }

        if (isset($criteria['year'])) {
            $where[] = 'release_date >= :year_start AND release_date < :year_end';
            $params['year_start'] = sprintf('%d-01-01', $criteria['year']);
            $params['year_end'] = sprintf('%d-01-01', $criteria['year'] + 1);
        }

        if (isset($criteria['min_rating'])) {
            $where[] = 'vote_average >= :min_rating';
            $params['min_rating'] = $criteria['min_rating'];
        }

        $sortMap = [
            'popularity.desc' => 'popularity DESC NULLS LAST',
            'popularity.asc' => 'popularity ASC NULLS LAST',
            'vote_average.desc' => 'vote_average DESC NULLS LAST',
            'vote_average.asc' => 'vote_average ASC NULLS LAST',
            'year.desc' => 'release_date DESC NULLS LAST',
            'year.asc' => 'release_date ASC NULLS LAST',
        ];
        $sort = $sortMap[$criteria['sort_by'] ?? 'popularity.desc'];
        $page = (int) $criteria['page'];
        $perPage = (int) $criteria['per_page'];
        $offset = ($page - 1) * $perPage;

        $countStatement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM movies WHERE ' . implode(' AND ', $where),
        );
        $countStatement->execute($params);
        $total = (int) $countStatement->fetchColumn();

        $statement = $this->pdo->prepare(
            'SELECT
                tmdb_id AS id,
                tmdb_id AS source_id,
                media_type,
                title,
                original_title,
                overview,
                poster_path,
                backdrop_path,
                release_date,
                vote_average,
                popularity,
                genre_ids,
                genres
             FROM movies
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY ' . $sort . '
             LIMIT :limit OFFSET :offset',
        );
        foreach ($params as $name => $value) {
            $statement->bindValue(':' . $name, $value);
        }
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        $results = array_map(
            fn (array $record): array => $this->decodeMediaRecord($record),
            $statement->fetchAll(),
        );

        return [
            'page' => $page,
            'results' => $results,
            'total_pages' => $total === 0 ? 0 : (int) ceil($total / $perPage),
            'total_results' => $total,
        ];
    }
}
