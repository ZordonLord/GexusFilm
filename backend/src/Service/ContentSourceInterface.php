<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Абстракция источника данных о фильмах и сериалах.
 *
 * Позволяет сервисам работать с любым провайдером контента
 * (TMDB, Кинопоиск, мок для тестов и т.д.) через единый контракт.
 */
interface ContentSourceInterface
{
    // -- Movies --

    /**
     * Популярные фильмы.
     */
    public function getPopularMovies(): array;

    /**
     * Фильмы с самым высоким рейтингом.
     */
    public function getTopRatedMovies(): array;

    /**
     * Трендовые фильмы за день.
     */
    public function getTrendingMoviesDay(): array;

    /**
     * Трендовые фильмы за неделю.
     */
    public function getTrendingMoviesWeek(): array;

    /**
     * Фильмы, идущие сейчас в кинотеатрах.
     */
    public function getNowPlayingMovies(): array;

    /**
     * Ожидаемые премьеры.
     */
    public function getUpcomingMovies(): array;

    /**
     * Список жанров фильмов.
     */
    public function getMovieGenres(): array;

    /**
     * Поиск фильмов по параметрам (discover).
     */
    public function discoverMovies(array $params = []): array;

    /**
     * Детальная информация о фильме по его ID.
     */
    public function getMovie(int $id): array;

    /**
     * Детали коллекции фильмов по её ID.
     */
    public function getMovieCollection(int $id): array;

    /**
     * Поиск фильмов по текстовому запросу.
     */
    public function search(string $query, array $params = []): array;

    /**
     * Поиск фильмов, сериалов и персон одним запросом.
     */
    public function searchMulti(string $query, array $params = []): array;

    /**
     * Поиск людей по имени.
     */
    public function searchPeople(string $query, array $params = []): array;

    /**
     * Детальная информация о персоне и её фильмографии.
     */
    public function getPerson(int $id): array;

    // -- TV Shows --

    /**
     * Трендовые сериалы за день.
     */
    public function getTrendingTvDay(): array;

    /**
     * Трендовые сериалы за неделю.
     */
    public function getTrendingTvWeek(): array;

    /**
     * Популярные сериалы.
     */
    public function getPopularTv(): array;

    /**
     * Сериалы с самым высоким рейтингом.
     */
    public function getTopRatedTv(): array;

    /**
     * Сериалы, идущие в эфире.
     */
    public function getOnTheAirTv(): array;

    /**
     * Сериалы, выходящие сегодня.
     */
    public function getAiringTodayTv(): array;

    /**
     * Список жанров сериалов.
     */
    public function getTvGenres(): array;

    /**
     * Детальная информация о сериале по его ID.
     */
    public function getTv(int $id): array;

    /**
     * Информация о конкретном сезоне сериала.
     */
    public function getTvSeason(int $seriesId, int $seasonNumber): array;

    /**
     * Поиск сериалов по текстовому запросу.
     */
    public function searchTv(string $query, array $params = []): array;

    /**
     * Поиск сериалов по параметрам (discover).
     */
    public function discoverTv(array $params = []): array;
}
