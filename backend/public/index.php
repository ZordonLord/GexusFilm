<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/routes.php';

use App\Response;
use App\Exception\NotFoundException;
use App\Seo\SiteRenderer;

$requestUri = $_SERVER['REQUEST_URI'];
$parsed = parse_url($requestUri);
$path = $parsed['path'] ?? '/';
$query = $parsed['query'] ?? '';

$path = preg_replace('#\.php$#', '', $path) ?? $path;
$path = rtrim($path, '/') ?: '/';

$queryParams = [];
parse_str($query, $queryParams);
$_GET = $queryParams;

$isMediaPage = preg_match('#^/(movie|tv)/[^/]+$#', $path) === 1;
$isPersonPage = preg_match('#^/person/[^/]+$#', $path) === 1;
$isSeoPage = in_array($path, [
    '/', '/movies', '/tv', '/discover', '/search', '/auth', '/profile', '/settings', '/favorites', '/history',
    '/watch-later', '/movie', '/tv', '/person',
], true) || $isMediaPage || $isPersonPage;

if (
    $_SERVER['REQUEST_METHOD'] === 'GET'
    && !str_starts_with($path, '/api/')
    && !str_starts_with($path, '/tmdb-image/')
    && ($isSeoPage || $path === '/robots.txt' || $path === '/sitemap.xml' || $path === '/llms.txt'
        || ($path !== '/' && !str_contains(basename($path), '.')))
) {
    $renderer = new SiteRenderer(dirname(__DIR__, 2) . '/frontend/dist/index.html');

    if ($path === '/robots.txt' || $path === '/sitemap.xml' || $path === '/llms.txt') {
        $loadCatalog = static function (string $route): array {
            return $route === '/movies'
                ? movie_controller()->getTrendingWeek()
                : tv_controller()->getTrendingWeek();
        };

        echo $renderer->renderSeoFile($path, $loadCatalog);
        exit;
    }

    try {
        echo $renderer->render($path, $queryParams, static function (string $route, ?int $id = null): array {
            if ($id !== null) {
                return match ($route) {
                    'movie' => movie_controller()->getMovie($id),
                    'tv' => tv_controller()->getTv($id),
                    'person' => person_controller()->getPerson($id),
                    default => throw new NotFoundException('Requested page was not found.'),
                };
            }

            return match ($route) {
                '/' => [
                    'movies' => movie_controller()->getTrendingWeek()['results'] ?? [],
                    'tv' => tv_controller()->getTrendingWeek()['results'] ?? [],
                ],
                '/movies' => movie_controller()->getTrendingWeek(),
                default => tv_controller()->getTrendingWeek(),
            };
        });
    } catch (Throwable $exception) {
        if ($exception instanceof NotFoundException) {
            http_response_code(404);
            header('Retry-After: 60');
            header('Content-Type: text/html; charset=utf-8');
            $title = 'Страница не найдена — GexusFilm';
            $message = 'Страница не найдена.';
            echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow"><title>'
                . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</title><meta name="description" content="'
                . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '"></head><body><main><h1>Страница не найдена</h1><p>'
                . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</p></main></body></html>';
            exit;
        }

        error_log('SEO page request failed: ' . $exception::class);
        $message = 'Данные временно недоступны. Попробуйте открыть страницу позже.';
        $title = 'Страница временно недоступна — GexusFilm';
        http_response_code(503);
        header('Retry-After: 60');
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow"><title>'
            . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</title><meta name="description" content="'
            . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '"></head><body><main><h1>Страница временно недоступна</h1><p>'
            . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</p></main></body></html>';
    }
    exit;
}

if ($query !== '') {
    $_SERVER['REQUEST_URI'] = $path . '?' . $query;
}

$isInfrastructureRoute = in_array($path, ['/api/health', '/api/ready'], true);
$router = createRouter(!$isInfrastructureRoute);

$isHealthRoute = $path === '/api/health';
$isOptionsRequest = $_SERVER['REQUEST_METHOD'] === 'OPTIONS';
$isApiRequest = str_starts_with($path, '/api/');

$requestBody = [];

if (in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT', 'DELETE'], true)) {
    $rawBody = file_get_contents('php://input', false, null, 0, 16385);

    if ($rawBody === false || strlen($rawBody) > 16384) {
        Response::json([
            'error' => [
                'code' => 'PAYLOAD_TOO_LARGE',
                'message' => 'Размер запроса превышает допустимый',
            ],
        ], 413);
        exit;
    }

    if (trim($rawBody) !== '') {
        try {
            $decodedBody = json_decode($rawBody, false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            Response::json([
                'error' => [
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'Тело запроса должно содержать корректный JSON-объект',
                ],
            ], 400);
            exit;
        }

        if (!$decodedBody instanceof stdClass) {
            Response::json([
                'error' => [
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'Тело запроса должно содержать JSON-объект',
                ],
            ], 400);
            exit;
        }

        $requestBody = (array) $decodedBody;
    }
}

if (!$isHealthRoute && !$isOptionsRequest && $isApiRequest) {
    $rateConfig = rate_limit_config();
    $bucket = in_array($path, ['/api/search', '/api/discover'], true) ? 'search' : 'default';
    $result = rate_limiter()->check(
        $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        $bucket,
        $rateConfig[$bucket],
        $rateConfig['window_seconds'],
    );
    $headers = [
        'X-RateLimit-Limit' => (string) $result->limit,
        'X-RateLimit-Remaining' => (string) $result->remaining,
        'X-RateLimit-Reset' => (string) $result->resetAt,
    ];

    if (!$result->allowed) {
        $headers['Retry-After'] = (string) $result->retryAfter;
        Response::json([
            'error' => [
                'code' => 'RATE_LIMITED',
                'message' => 'Слишком много запросов',
            ],
        ], 429, $headers);

        exit;
    }

    $authActions = [
        '/api/auth/register' => 'register',
        '/api/auth/login' => 'login',
        '/api/auth/verify-email' => 'verify',
        '/api/auth/resend-verification' => 'resend',
        '/api/auth/forgot-password' => 'forgot',
        '/api/auth/reset-password' => 'reset',
    ];
    if (isset($authActions[$path])) {
        $authAction = $authActions[$path];
        $authLimits = auth_rate_limit_config();
        try {
            $authResult = auth_rate_limiter()->check(
                $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'auth-' . $authAction,
                $authLimits[$authAction],
                $authLimits['window_seconds'],
            );
        } catch (Throwable $exception) {
            error_log('Authentication rate limiter unavailable: ' . $exception::class);
            Response::json([
                'error' => [
                    'code' => 'SERVICE_UNAVAILABLE',
                    'message' => 'Сервис временно недоступен',
                ],
            ], 503, ['Retry-After' => '30']);
            exit;
        }

        if (!$authResult->allowed) {
            Response::json([
                'error' => [
                    'code' => 'RATE_LIMITED',
                    'message' => 'Слишком много попыток. Повторите позже',
                ],
            ], 429, ['Retry-After' => (string) $authResult->retryAfter]);
            exit;
        }
    }

    foreach ($headers as $name => $value) {
        header($name . ': ' . $value);
    }
}

$router->dispatch($_SERVER['REQUEST_METHOD'], $path, $requestBody);
