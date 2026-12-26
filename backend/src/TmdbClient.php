<?php

declare(strict_types=1);

namespace App;

use App\Service\ContentSourceInterface;
use App\Exception\UpstreamDataException;
use App\Exception\UpstreamException;
use App\Exception\UpstreamTimeoutException;
use JsonException;

class TmdbClient implements ContentSourceInterface
{
    private string $apiKey;
    private string $baseUrl = 'https://api.themoviedb.org/3';

    public function __construct(string $apiKey, ?string $caBundle = null)
    {
        $this->apiKey = $apiKey;
        $this->caBundle = $caBundle;
    }

    private ?string $caBundle;

    private function request(string $endpoint, array $params = [], bool $notFoundIsExpected = false): array
    {
        $params['api_key'] = $this->apiKey;
        $params['language'] = 'ru-RU';

        $url = $this->baseUrl . $endpoint . '?' . http_build_query($params);

        $ch = curl_init($url);

        $curlOptions = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            // API-ключ находится в query string, поэтому нельзя передавать его на внешний redirect.
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];

        if ($this->caBundle !== null) {
            $curlOptions[CURLOPT_CAINFO] = $this->caBundle;
        }

        curl_setopt_array($ch, $curlOptions);

        $response = curl_exec($ch);

        if ($response === false) {
            $errorCode = curl_errno($ch);
            curl_close($ch);

            if (in_array($errorCode, [CURLE_OPERATION_TIMEDOUT, CURLE_COULDNT_CONNECT], true)) {
                throw new UpstreamTimeoutException('TMDB request timed out.');
            }

            throw new UpstreamException('TMDB request failed.');
        }

        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 404 && $notFoundIsExpected) {
            throw new \App\Exception\NotFoundException('Requested media was not found.');
        }

        if ($httpCode === 408 || $httpCode === 504) {
            throw new UpstreamTimeoutException('TMDB request timed out.');
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            throw new UpstreamException('TMDB returned an upstream error.');
        }

        try {
            $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new UpstreamDataException('TMDB returned invalid data.', 0, $exception);
        }

        if (!is_array($data)) {
            throw new UpstreamDataException('TMDB response has an invalid structure.');
        }

        return $data;
    }

    // -- Movies --

    public function getPopularMovies(): array
    {
        return $this->request('/movie/popular');
    }

    public function getTopRatedMovies(): array
    {
        return $this->request('/movie/top_rated');
    }

    public function getTrendingMoviesDay(): array
    {
        return $this->request('/trending/movie/day');
    }

    public function getTrendingMoviesWeek(): array
    {
        return $this->request('/trending/movie/week');
    }

    public function getNowPlayingMovies(): array
    {
        return $this->request('/movie/now_playing');
    }

    public function getUpcomingMovies(): array
    {
        return $this->request('/movie/upcoming');
    }

    public function getMovieGenres(): array
    {
        return $this->request('/genre/movie/list');
    }

    public function discoverMovies(array $params = []): array
    {
        return $this->request('/discover/movie', $params);
    }

    public function getMovie(int $id): array
    {
        return $this->request("/movie/$id", [
            'append_to_response' => 'credits,videos,images,recommendations,release_dates,watch/providers,alternative_titles,translations',
            'include_image_language' => 'ru,en,null',
        ], true);
    }

    public function getMovieCollection(int $id): array
    {
        return $this->request("/collection/$id");
    }

    public function search(string $query, array $params = []): array
    {
        return $this->request('/search/movie', array_merge(['query' => $query], $params));
    }

    public function searchMulti(string $query, array $params = []): array
    {
        return $this->request('/search/multi', array_merge(['query' => $query], $params));
    }

    public function searchPeople(string $query, array $params = []): array
    {
        return $this->request('/search/person', array_merge(['query' => $query], $params));
    }

    public function getPerson(int $id): array
    {
        return $this->request("/person/$id", [
            'append_to_response' => 'combined_credits,external_ids',
        ], true);
    }

    // -- TV Shows --

    public function getTrendingTvDay(): array
    {
        return $this->request('/trending/tv/day');
    }

    public function getTrendingTvWeek(): array
    {
        return $this->request('/trending/tv/week');
    }

    public function getPopularTv(): array
    {
        return $this->request('/tv/popular');
    }

    public function getTopRatedTv(): array
    {
        return $this->request('/tv/top_rated');
    }

    public function getOnTheAirTv(): array
    {
        return $this->request('/tv/on_the_air');
    }

    public function getAiringTodayTv(): array
    {
        return $this->request('/tv/airing_today');
    }

    public function getTvGenres(): array
    {
        return $this->request('/genre/tv/list');
    }

    public function getTv(int $id): array
    {
        return $this->request("/tv/$id", [
            'append_to_response' => 'credits,videos,images,recommendations,watch/providers,alternative_titles,translations,content_ratings',
            'include_image_language' => 'ru,en,null',
        ], true);
    }

    public function getTvSeason(int $seriesId, int $seasonNumber): array
    {
        return $this->request("/tv/$seriesId/season/$seasonNumber");
    }

    public function searchTv(string $query, array $params = []): array
    {
        return $this->request('/search/tv', array_merge(['query' => $query], $params));
    }

    public function discoverTv(array $params = []): array
    {
        return $this->request('/discover/tv', $params);
    }
}
