<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/routes/admin.php';

use App\Database;
use App\Router;
use App\Response;

function createRouter(bool $withCatalogControllers = true): Router
{
    $router = new Router();

    $router->get('/api/health', static function (array $params): void {
        json_response([
            'status' => 'ok',
            'services' => [
                'postgresql' => 'configured',
                'tmdb' => 'configured',
            ],
        ], 200);
    });

    $router->get('/api/ready', static function (array $params): void {
        $databaseReady = Database::ping();

        Response::json([
            'status' => $databaseReady ? 'ok' : 'degraded',
            'checks' => [
                'database' => $databaseReady ? 'ok' : 'unavailable',
            ],
        ], $databaseReady ? 200 : 503, ['Cache-Control' => 'no-store']);
    });

    // Инфраструктурные проверки не должны создавать каталоговые контроллеры
    // и их подключения к БД: иначе /api/ready сам становится медленным при сбое БД.
    if (!$withCatalogControllers) {
        return $router;
    }

    $router->get('/api/auth/csrf', static function (array $params): void {
        json_response(auth_controller()->csrf());
    });

    $router->get('/api/auth/session', static function (array $params): void {
        json_response(auth_controller()->currentUser());
    });

    $router->post('/api/auth/register', static function (array $params): void {
        json_response(auth_controller()->register($params, request_csrf_token()), 202);
    });

    $router->post('/api/auth/verify-email', static function (array $params): void {
        json_response(auth_controller()->verifyEmail($params, request_csrf_token()));
    });

    $router->post('/api/auth/resend-verification', static function (array $params): void {
        json_response(
            auth_controller()->resendVerification($params, request_csrf_token()),
            202,
        );
    });

    $router->post('/api/auth/forgot-password', static function (array $params): void {
        json_response(auth_controller()->forgotPassword($params, request_csrf_token()), 202);
    });

    $router->post('/api/auth/reset-password', static function (array $params): void {
        json_response(auth_controller()->resetPassword($params, request_csrf_token()));
    });

    $router->post('/api/auth/login', static function (array $params): void {
        json_response(auth_controller()->login($params, request_csrf_token()));
    });

    $router->get('/api/me', static function (array $params): void {
        json_response(auth_controller()->profile());
    });

    $router->post('/api/auth/logout', static function (array $params): void {
        json_response(auth_controller()->logout(request_csrf_token()));
    });

    $router->get('/api/comments/latest', static function (array $params): void {
        json_response(comment_controller()->latest($params));
    });

    $router->get('/api/media/{media_type}/{source_id}/comments', static function (array $params): void {
        json_response(comment_controller()->getForMedia($params));
    });

    $router->post('/api/media/{media_type}/{source_id}/comments', static function (array $params): void {
        $result = comment_controller()->create($params, request_body_csrf_token($params));
        json_response($result, isset($result['comment']) ? 201 : 202);
    });

    $router->delete('/api/comments/{comment_id}', static function (array $params): void {
        json_response(comment_controller()->destroy(
            (int) ($params['comment_id'] ?? 0),
            request_body_csrf_token($params),
        ));
    });

    $router->get('/api/me/settings', static function (array $params): void {
        json_response(auth_controller()->settings());
    });

    $router->put('/api/me/settings', static function (array $params): void {
        json_response(auth_controller()->updateSettings($params, request_body_csrf_token($params)));
    });

    $router->delete('/api/me/account', static function (array $params): void {
        json_response(auth_controller()->deleteAccount($params, request_body_csrf_token($params)));
    });

    $router->get('/api/me/favorites', static function (array $params): void {
        json_response(user_media_controller()->getFavorites());
    });

    $router->get('/api/me/favorites/count', static function (array $params): void {
        json_response(user_media_controller()->getFavoritesCount());
    });

    $router->get('/api/me/history', static function (array $params): void {
        json_response(user_media_controller()->getHistory());
    });

    $router->get('/api/me/favorites/{media_type}/{source_id}', static function (array $params): void {
        json_response(user_media_controller()->getFavoriteStatus(
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
        ));
    });

    $router->post('/api/me/favorites/{media_type}/{source_id}', static function (array $params): void {
        json_response(user_media_controller()->addFavorite(
            request_body_csrf_token($params),
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
        ));
    });

    $router->get('/api/media/{media_type}/{source_id}/list-stats', static function (array $params): void {
        json_response(user_media_controller()->getMediaListStats(
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
        ));
    });

    $router->delete('/api/me/favorites/{media_type}/{source_id}', static function (array $params): void {
        json_response(user_media_controller()->removeFavorite(
            request_body_csrf_token($params),
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
        ));
    });

    $router->post('/api/me/history/{media_type}/{source_id}', static function (array $params): void {
        json_response(user_media_controller()->recordVisit(
            request_body_csrf_token($params),
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
        ));
    });

    $router->delete('/api/me/history', static function (array $params): void {
        json_response(user_media_controller()->clearHistory(request_body_csrf_token($params)));
    });

    $router->get('/api/me/watch-later', static function (array $params): void {
        json_response(user_media_controller()->getWatchLater());
    });

    $router->get('/api/me/watch-later/count', static function (array $params): void {
        json_response(user_media_controller()->getWatchLaterCount());
    });

    $router->get('/api/me/watch-later/{media_type}/{source_id}', static function (array $params): void {
        json_response(user_media_controller()->getWatchLaterStatus(
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
        ));
    });

    $router->post('/api/me/watch-later/{media_type}/{source_id}', static function (array $params): void {
        $listStatus = $params['list_status'] ?? null;
        json_response(user_media_controller()->addToWatchLater(
            request_body_csrf_token($params),
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
            is_string($listStatus) && $listStatus !== '' ? $listStatus : null,
        ));
    });

    $router->post('/api/me/watch-later/{media_type}/{source_id}/list-status', static function (array $params): void {
        $listStatus = $params['list_status'] ?? null;
        json_response(user_media_controller()->setWatchLaterStatus(
            request_body_csrf_token($params),
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
            is_string($listStatus) ? $listStatus : null,
        ));
    });

    $router->delete('/api/me/watch-later/{media_type}/{source_id}', static function (array $params): void {
        json_response(user_media_controller()->removeFromWatchLater(
            request_body_csrf_token($params),
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
        ));
    });

    $router->get('/api/media/{media_type}/{source_id}/ratings', static function (array $params): void {
        json_response(user_media_controller()->getRatings(
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
        ));
    });

    $router->put('/api/me/ratings/{media_type}/{source_id}', static function (array $params): void {
        json_response(user_media_controller()->rateMedia(
            request_body_csrf_token($params),
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
            $params['rating'] ?? null,
        ));
    });

    $router->delete('/api/me/ratings/{media_type}/{source_id}', static function (array $params): void {
        json_response(user_media_controller()->removeRating(
            request_body_csrf_token($params),
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
        ));
    });

    $router->get('/api/me/progress/{media_type}/{source_id}', static function (array $params): void {
        json_response(user_media_controller()->getProgress(
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
        ));
    });

    $router->post(
        '/api/me/progress/{media_type}/{source_id}/episodes/{season_number}/{episode_number}',
        static function (array $params): void {
            json_response(user_media_controller()->markEpisode(
                request_body_csrf_token($params),
                (string) ($params['media_type'] ?? ''),
                (int) ($params['source_id'] ?? 0),
                (int) ($params['season_number'] ?? 0),
                (int) ($params['episode_number'] ?? 0),
            ));
        },
    );

    $router->delete(
        '/api/me/progress/{media_type}/{source_id}/episodes/{season_number}/{episode_number}',
        static function (array $params): void {
            json_response(user_media_controller()->unmarkEpisode(
                request_body_csrf_token($params),
                (string) ($params['media_type'] ?? ''),
                (int) ($params['source_id'] ?? 0),
                (int) ($params['season_number'] ?? 0),
                (int) ($params['episode_number'] ?? 0),
            ));
        },
    );

    $router->delete('/api/me/progress/{media_type}/{source_id}', static function (array $params): void {
        json_response(user_media_controller()->resetProgress(
            request_body_csrf_token($params),
            (string) ($params['media_type'] ?? ''),
            (int) ($params['source_id'] ?? 0),
        ));
    });

    $router->get('/api/media/{media_type}/{source_id}/watch-availability', static function (array $params): void {
        json_response(watch_availability_controller()->get($params));
    });

    $router->get('/api/analytics/public', static function (array $params): void {
        json_response(analytics_controller()->getPublicStats());
    });

    $movieController = movie_controller();
    $tvController = tv_controller();
    $searchController = search_controller();

    // ═══════════════════════════════════════════════════════════════
    //  НОВЫЕ REST-маршруты (целевое состояние)
    // ═══════════════════════════════════════════════════════════════

    // ── Фильмы ───────────────────────────────────────────────────

    // Трендовые фильмы
    $router->get('/api/movies/trending', static function (array $params) use ($movieController): void {
        $data = $movieController->getTrending();
        json_response($data);
    });

    // Популярные фильмы
    $router->get('/api/movies/popular', static function (array $params) use ($movieController): void {
        $data = $movieController->getPopular();
        json_response($data);
    });

    // Фильмы с самым высоким рейтингом
    $router->get('/api/movies/top-rated', static function (array $params) use ($movieController): void {
        $data = $movieController->getTopRated();
        json_response($data);
    });

    // Фильмы в тренде за неделю
    $router->get('/api/movies/trending-week', static function (array $params) use ($movieController): void {
        $data = $movieController->getTrendingWeek();
        json_response($data);
    });

    // Новые фильмы за последние 365 дней
    $router->get('/api/movies/new', static function (array $params) use ($movieController): void {
        $data = $movieController->getNew();
        json_response($data);
    });

    // Фильмы в кинотеатрах сейчас
    $router->get('/api/movies/now-playing', static function (array $params) use ($movieController): void {
        $data = $movieController->getNowPlaying();
        json_response($data);
    });

    // Ожидаемые премьеры фильмов
    $router->get('/api/movies/upcoming', static function (array $params) use ($movieController): void {
        $data = $movieController->getUpcoming();
        json_response($data);
    });

    $router->get('/api/movie-collections/{id}', static function (array $params) use ($movieController): void {
        $id = (int) ($params['id'] ?? 0);
        json_response($movieController->getMovieCollection($id));
    });

    // Детали фильма по ID
    $router->get('/api/movies/{id}', static function (array $params) use ($movieController): void {
        $id = (int) ($params['id'] ?? 0);
        $data = $movieController->getMovie($id);
        json_response($data);
    });

    // ── Сериалы ─────────────────────────────────────────────────

    // Трендовые сериалы
    $router->get('/api/tv-shows/trending', static function (array $params) use ($tvController): void {
        $data = $tvController->getTrending();
        json_response($data);
    });

    // Сериалы в тренде за неделю
    $router->get('/api/tv-shows/trending-week', static function (array $params) use ($tvController): void {
        $data = $tvController->getTrendingWeek();
        json_response($data);
    });

    // Популярные сериалы
    $router->get('/api/tv-shows/popular', static function (array $params) use ($tvController): void {
        $data = $tvController->getPopular();
        json_response($data);
    });

    // Сериалы с самым высоким рейтингом
    $router->get('/api/tv-shows/top-rated', static function (array $params) use ($tvController): void {
        $data = $tvController->getTopRated();
        json_response($data);
    });

    // Новые сериалы за последние 365 дней
    $router->get('/api/tv-shows/new', static function (array $params) use ($tvController): void {
        $data = $tvController->getNew();
        json_response($data);
    });

    // Сериалы в эфире сейчас
    $router->get('/api/tv-shows/on-the-air', static function (array $params) use ($tvController): void {
        $data = $tvController->getOnTheAir();
        json_response($data);
    });

    // Сериалы, выходящие сегодня
    $router->get('/api/tv-shows/airing-today', static function (array $params) use ($tvController): void {
        $data = $tvController->getAiringToday();
        json_response($data);
    });

    // Детали сериала по ID (без ID — популярные)
    $router->get('/api/tv-shows/{id}', static function (array $params) use ($tvController): void {
        $id = (int) ($params['id'] ?? 0);

        if ($id > 0) {
            $data = $tvController->getTv($id);
            json_response($data);
        } else {
            $data = $tvController->getPopular();
            json_response($data);
        }
    });

    // Информация о сезоне сериала
    $router->get('/api/tv-shows/{id}/season/{number}', static function (array $params) use ($tvController): void {
        $seriesId = (int) ($params['id'] ?? 0);
        $seasonNumber = (int) ($params['number'] ?? 0);
        $data = $tvController->getSeason($seriesId, $seasonNumber);
        json_response($data);
    });

    // ── Общие (фильмы + сериалы) ────────────────────────────────

    // Трендовые: ?type=all (фильмы) или ?type=tv (сериалы)
    $router->get('/api/trending', static function (array $params) use ($movieController, $tvController): void {
        $type = $params['type'] ?? 'all';

        if ($type === 'tv') {
            $data = $tvController->getTrending();
        } else {
            $data = $movieController->getTrending();
        }

        json_response($data);
    });

    // Жанры: ?type=movie или ?type=tv
    $router->get('/api/genres', static function (array $params) use ($movieController, $tvController): void {
        $type = $params['type'] ?? 'movie';

        if ($type === 'tv') {
            $data = $tvController->getGenres();
        } else {
            $data = $movieController->getGenres();
        }

        json_response($data);
    });

    // Поиск: ?q=запрос&type=movie|tv
    $router->get('/api/search', static function (array $params) use ($searchController): void {
        json_response($searchController->search($params));
    });

    // Персона и её фильмография
    $router->get('/api/people/{id}', static function (array $params): void {
        json_response(person_controller()->getPerson((int) ($params['id'] ?? 0)));
    });

    // Discover (подборка): ?type=movie|tv&genre_id=&page=
    $router->get('/api/discover', static function (array $params) use ($searchController): void {
        json_response($searchController->discover($params));
    });

    // ── Админка ─────────────────────────────────────────────────
    register_admin_routes($router);

    return $router;
}
