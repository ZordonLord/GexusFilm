<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\NotFoundException;
use App\Repository\MovieRepository;
use InvalidArgumentException;

final class PersonService
{
    private const VALID_MEDIA_TYPES = ['movie', 'tv'];

    public function __construct(
        private ContentSourceInterface $contentSource,
        private ?MovieRepository $repository,
    ) {
    }

    /**
     * Персона и нормализованная фильмография из combined_credits.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     biography: string,
     *     birthday: string|null,
     *     deathday: string|null,
     *     place_of_birth: string|null,
     *     profile_path: string|null,
     *     known_for_department: string|null,
     *     also_known_as: list<string>,
     *     external_ids: array<string, string>,
     *     cast: list<array<string, mixed>>,
     *     crew: list<array<string, mixed>>
     * }
     */
    public function getPersonDetails(int $id): array
    {
        if ($id < 1) {
            throw new InvalidArgumentException('Person ID must be positive');
        }

        $cacheKey = CacheKeyFactory::person($id);
        $raw = $this->repository?->getCachedResponse($cacheKey);

        if ($raw === null) {
            $raw = $this->contentSource->getPerson($id);
            $this->repository?->saveCachedResponse($cacheKey, $raw, cache_ttl_minutes());
        }

        $person = $this->normalizePerson($raw, $id);

        if ($person['name'] === '') {
            throw new NotFoundException('Requested person was not found.');
        }

        return $person;
    }

    private function normalizePerson(array $raw, int $id): array
    {
        $combinedCredits = is_array($raw['combined_credits'] ?? null) ? $raw['combined_credits'] : [];

        return [
            'id' => (int) ($raw['id'] ?? $id),
            'name' => trim((string) ($raw['name'] ?? '')),
            'biography' => trim((string) ($raw['biography'] ?? '')),
            'birthday' => $this->nullableString($raw['birthday'] ?? null),
            'deathday' => $this->nullableString($raw['deathday'] ?? null),
            'place_of_birth' => $this->nullableString($raw['place_of_birth'] ?? null),
            'profile_path' => $this->nullableString($raw['profile_path'] ?? null),
            'known_for_department' => $this->nullableString($raw['known_for_department'] ?? null),
            'also_known_as' => array_values(array_filter(
                array_map(
                    static fn (mixed $name): string => trim((string) $name),
                    is_array($raw['also_known_as'] ?? null) ? $raw['also_known_as'] : [],
                ),
                static fn (string $name): bool => $name !== '',
            )),
            'external_ids' => $this->normalizeExternalIds($raw['external_ids'] ?? []),
            'cast' => $this->normalizeCredits(
                is_array($combinedCredits['cast'] ?? null) ? $combinedCredits['cast'] : [],
                false,
            ),
            'crew' => $this->normalizeCredits(
                is_array($combinedCredits['crew'] ?? null) ? $combinedCredits['crew'] : [],
                true,
            ),
        ];
    }

    /** @return array<string, string> */
    private function normalizeExternalIds(mixed $externalIds): array
    {
        if (!is_array($externalIds)) {
            return [];
        }

        $allowed = ['imdb_id', 'instagram_id', 'twitter_id', 'facebook_id'];
        $normalized = [];

        foreach ($allowed as $key) {
            $value = trim((string) ($externalIds[$key] ?? ''));
            if ($value !== '') {
                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normalizeCredits(array $credits, bool $isCrew): array
    {
        $normalized = [];

        foreach ($credits as $credit) {
            if (!is_array($credit)) {
                continue;
            }

            $mediaType = (string) ($credit['media_type'] ?? '');
            $mediaId = (int) ($credit['id'] ?? 0);
            $title = trim((string) ($credit['title'] ?? $credit['name'] ?? ''));

            if (
                !in_array($mediaType, self::VALID_MEDIA_TYPES, true)
                || $mediaId < 1
                || $title === ''
            ) {
                continue;
            }

            $key = $mediaType . ':' . $mediaId;
            $releaseDate = (string) ($credit['release_date'] ?? $credit['first_air_date'] ?? '');
            $year = preg_match('/^\d{4}/', $releaseDate) === 1
                ? (int) substr($releaseDate, 0, 4)
                : 0;

            if ($isCrew) {
                $job = trim((string) ($credit['job'] ?? ''));
                $department = trim((string) ($credit['department'] ?? ''));

                if (isset($normalized[$key])) {
                    if ($job !== '') {
                        $normalized[$key]['jobs'][] = $job;
                    }
                    continue;
                }

                $normalized[$key] = [
                    'id' => $mediaId,
                    'media_type' => $mediaType,
                    'title' => $title,
                    'release_date' => $releaseDate,
                    'year' => $year,
                    'poster_path' => $this->nullableString($credit['poster_path'] ?? null),
                    'vote_average' => (float) ($credit['vote_average'] ?? 0),
                    'popularity' => (float) ($credit['popularity'] ?? 0),
                    'jobs' => $job !== '' ? [$job] : [],
                    'job' => $job,
                    'department' => $department,
                ];
                continue;
            }

            if (isset($normalized[$key])) {
                continue;
            }

            $normalized[$key] = [
                'id' => $mediaId,
                'media_type' => $mediaType,
                'title' => $title,
                'release_date' => $releaseDate,
                'year' => $year,
                'poster_path' => $this->nullableString($credit['poster_path'] ?? null),
                'vote_average' => (float) ($credit['vote_average'] ?? 0),
                'popularity' => (float) ($credit['popularity'] ?? 0),
                'character' => $this->nullableString($credit['character'] ?? null),
            ];
        }

        $credits = array_values($normalized);

        if ($isCrew) {
            foreach ($credits as &$credit) {
                $credit['jobs'] = array_values(array_unique($credit['jobs']));
                $credit['job'] = implode(', ', $credit['jobs']);
            }
            unset($credit);
        }

        usort($credits, static function (array $left, array $right): int {
            if ($left['year'] !== $right['year']) {
                return $right['year'] <=> $left['year'];
            }

            if ($left['popularity'] !== $right['popularity']) {
                return $right['popularity'] <=> $left['popularity'];
            }

            return strcmp($left['title'], $right['title']);
        });

        return $credits;
    }

    private function nullableString(mixed $value): ?string
    {
        $string = trim((string) ($value ?? ''));

        return $string === '' ? null : $string;
    }
}
