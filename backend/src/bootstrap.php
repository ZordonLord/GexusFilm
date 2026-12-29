<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/config.php';

use App\Database;
use App\Response;
use App\Service\MovieService;
use App\Service\TvService;
use App\Service\PersonService;
use App\Http\Controllers\MovieController;
use App\Http\Controllers\TvController;
use App\Http\Controllers\PersonController;
use App\Repository\MovieRepository;
use App\Repository\WatchAvailabilityRepository;
use App\Service\WatchAvailabilityService;
use App\Http\Controllers\WatchAvailabilityController;
use App\Service\RateLimitCheckerInterface;
use App\Service\SearchService;
use App\Repository\SearchRepository;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\AuthController;
use App\Http\AuthSession;
use App\Repository\UserRepository;
use App\Repository\EmailVerificationRepository;
use App\Repository\PasswordResetRepository;
use App\Repository\EmailOutboxRepository;
use App\Repository\RememberTokenRepository;
use App\Repository\UserMediaRepository;
use App\Repository\CommentRepository;
use App\Service\CommentSanitizer;
use App\Service\CommentService;
use App\Service\TmdbMediaSnapshotProvider;
use App\Http\Controllers\CommentController;
use App\Service\AuthService;
use App\Service\PasswordResetService;
use App\Service\RegistrationService;
use App\Service\UserMediaService;
use App\Http\Controllers\UserMediaController;
use App\Service\AnalyticsService;
use App\Http\Controllers\AnalyticsController;
use App\Repository\AdminRepository;
use App\Service\AdminAuditService;
use App\Service\AdminGuard;
use App\Service\AdminService;
use App\Service\BackupService;
use App\Service\UmamiSsoService;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AdminCommentController;
use App\Http\Controllers\AdminSystemController;
use App\Http\Controllers\AdminBackupController;
use App\Http\Controllers\AdminUmamiController;
use App\Infrastructure\Resilience\FileRateLimiter;
use App\Infrastructure\Resilience\ProtectedContentSource;
use App\Infrastructure\Resilience\CircuitBreaker;
use App\Infrastructure\Resilience\FileRequestLimiter;
use App\Infrastructure\Resilience\FileSingleflight;
use App\Infrastructure\Mail\OutboxEmailSender;
use App\Infrastructure\Security\CloudflareTurnstileVerifier;
use GuzzleHttp\Client;

function movie_repository(): ?MovieRepository
{
    try {
        return new MovieRepository(Database::connect());
    } catch (Throwable $exception) {
        error_log('Database unavailable: ' . $exception->getMessage());

        return null;
    }
}

function content_source(): \App\Service\ContentSourceInterface
{
    static $source;

    if ($source instanceof \App\Service\ContentSourceInterface) {
        return $source;
    }

    $config = tmdb_protection_config();
    $source = new ProtectedContentSource(
        new \App\TmdbClient(tmdb_api_key(), tmdb_ca_bundle()),
        new FileSingleflight(
            $config['coordination_directory'],
            $config['singleflight_timeout_ms'],
            $config['singleflight_result_ttl'],
        ),
        new FileRequestLimiter(
            $config['coordination_directory'],
            $config['requests_per_second'],
            $config['max_concurrent'],
            $config['queue_timeout_ms'],
        ),
        new CircuitBreaker(
            $config['coordination_directory'],
            $config['circuit_failure_threshold'],
            $config['circuit_cooldown_seconds'],
        ),
    );

    return $source;
}

function movie_service(): MovieService
{
    return new MovieService(content_source(), movie_repository());
}

function movie_controller(): MovieController
{
    return new MovieController(movie_service());
}

function tv_service(): TvService
{
    return new TvService(content_source(), movie_repository());
}

function tv_controller(): TvController
{
    return new TvController(tv_service());
}

function watch_availability_repository(): ?WatchAvailabilityRepository
{
    try {
        return new WatchAvailabilityRepository(Database::connect());
    } catch (Throwable $exception) {
        error_log('Watch availability database unavailable: ' . $exception->getMessage());

        return null;
    }
}

function watch_availability_service(): WatchAvailabilityService
{
    $config = watch_availability_config();

    return new WatchAvailabilityService(
        watch_availability_repository(),
        $config['enabled_providers'],
        $config['max_pending'],
    );
}

function watch_availability_controller(): WatchAvailabilityController
{
    return new WatchAvailabilityController(watch_availability_service());
}

function person_service(): PersonService
{
    return new PersonService(content_source(), movie_repository());
}

function person_controller(): PersonController
{
    return new PersonController(person_service());
}

function search_repository(): SearchRepository
{
    return new SearchRepository(movie_repository());
}

function search_service(): SearchService
{
    return new SearchService(
        content_source(),
        search_repository(),
        movie_repository(),
    );
}

function search_controller(): SearchController
{
    return new SearchController(search_service());
}

function auth_controller(): AuthController
{
    static $controller = null;

    if ($controller instanceof AuthController) {
        return $controller;
    }

    $pdo = Database::connect();
    $users = new UserRepository($pdo);
    $roles = new AdminRepository($pdo);
    $captchaConfig = turnstile_config();
    $turnstile = $captchaConfig['configured']
        ? new CloudflareTurnstileVerifier(
            new Client(['http_errors' => false]),
            $captchaConfig['secret_key'],
            $captchaConfig['allowed_hostnames'],
        )
        : null;

    $emailSender = new OutboxEmailSender(
        new EmailOutboxRepository($pdo),
        email_delivery_config(),
    );

    $controller = new AuthController(
        new AuthService($users, $roles),
        new RegistrationService(
            $users,
            new EmailVerificationRepository($pdo),
            $emailSender,
            $turnstile,
            app_environment() !== 'development',
        ),
        new PasswordResetService(
            $users,
            new PasswordResetRepository($pdo),
            $emailSender,
            $turnstile,
            app_environment() !== 'development',
        ),
        new AuthSession($users, new RememberTokenRepository($pdo)),
    );

    return $controller;
}

function user_media_controller(): UserMediaController
{
    static $controller = null;

    if ($controller instanceof UserMediaController) {
        return $controller;
    }

    $pdo = Database::connect();
    $users = new UserRepository($pdo);
    $controller = new UserMediaController(
        new UserMediaService(new UserMediaRepository($pdo)),
        new AuthSession($users, new RememberTokenRepository($pdo)),
    );

    return $controller;
}

function analytics_controller(): AnalyticsController
{
    static $controller = null;

    if ($controller instanceof AnalyticsController) {
        return $controller;
    }

    $controller = new AnalyticsController(new AnalyticsService());

    return $controller;
}

function comment_controller(): CommentController
{
    static $controller = null;

    if ($controller instanceof CommentController) {
        return $controller;
    }

    $pdo = Database::connect();
    $users = new UserRepository($pdo);
    $captchaConfig = turnstile_config();
    $turnstile = $captchaConfig['configured']
        ? new CloudflareTurnstileVerifier(
            new Client(['http_errors' => false]),
            $captchaConfig['secret_key'],
            $captchaConfig['allowed_hostnames'],
        )
        : null;
    $captchaRequired = filter_var(
        env_value('COMMENTS_TURNSTILE_REQUIRED', app_environment() !== 'development' ? 'true' : 'false'),
        FILTER_VALIDATE_BOOLEAN,
    );

    $controller = new CommentController(
        new CommentService(
            new CommentRepository($pdo),
            $users,
            new CommentSanitizer(),
            new TmdbMediaSnapshotProvider(movie_service(), tv_service()),
            rate_limiter(),
            $turnstile,
            $captchaRequired,
        ),
        new AuthSession($users, new RememberTokenRepository($pdo)),
    );

    return $controller;
}

function admin_pdo(): PDO
{
    static $pdo = null;

    if (!$pdo instanceof PDO) {
        $pdo = Database::connect();
    }

    return $pdo;
}

function admin_guard(): AdminGuard
{
    $pdo = admin_pdo();
    $users = new UserRepository($pdo);

    return new AdminGuard(
        new AuthSession($users, new RememberTokenRepository($pdo)),
        new AdminRepository($pdo),
        $users,
    );
}

function admin_service(): AdminService
{
    $repository = new AdminRepository(admin_pdo());

    return new AdminService(
        $repository,
        new UserRepository(admin_pdo()),
        new AdminAuditService($repository),
    );
}

function admin_dashboard_controller(): AdminDashboardController
{
    return new AdminDashboardController(
        admin_guard(),
        admin_service(),
        new BackupService(),
        new UmamiSsoService(),
        new AdminAuditService(new AdminRepository(admin_pdo())),
    );
}

function admin_user_controller(): AdminUserController
{
    return new AdminUserController(admin_guard(), admin_service());
}

function admin_comment_controller(): AdminCommentController
{
    return new AdminCommentController(admin_guard(), admin_service());
}

function admin_system_controller(): AdminSystemController
{
    $config = tmdb_protection_config();

    return new AdminSystemController(
        admin_guard(),
        admin_service(),
        new FileSingleflight(
            $config['coordination_directory'],
            $config['singleflight_timeout_ms'],
            $config['singleflight_result_ttl'],
        ),
        $config['coordination_max_bytes'],
        $config['coordination_max_files'],
    );
}

function admin_backup_controller(): AdminBackupController
{
    return new AdminBackupController(
        admin_guard(),
        new BackupService(),
        new AdminAuditService(new AdminRepository(admin_pdo())),
    );
}

function admin_umami_controller(): AdminUmamiController
{
    return new AdminUmamiController(
        admin_guard(),
        new UmamiSsoService(),
        new AdminAuditService(new AdminRepository(admin_pdo())),
    );
}

function rate_limiter(): RateLimitCheckerInterface
{
    static $limiter = null;

    if ($limiter instanceof RateLimitCheckerInterface) {
        return $limiter;
    }

    try {
        $fallback = new FileRateLimiter(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gexusfilm-rate-limit');
    } catch (Throwable $exception) {
        error_log('File rate limiter initialization failed: ' . $exception->getMessage());
        $fallback = null;
    }

    $limiter = $fallback ?? new \App\Infrastructure\Resilience\FailOpenRateLimiter();

    return $limiter;
}

function auth_rate_limiter(): RateLimitCheckerInterface
{
    static $limiter = null;

    if ($limiter instanceof RateLimitCheckerInterface) {
        return $limiter;
    }

    $limiter = new FileRateLimiter(
        sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gexusfilm-auth-rate-limit',
    );

    return $limiter;
}

function json_response(array $data, ?int $status = null): void
{
    Response::json($data, $status);
}

function request_csrf_token(): string
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

    return is_string($token) ? $token : '';
}

function request_body_csrf_token(array $params): string
{
    $headerToken = request_csrf_token();
    if ($headerToken !== '') {
        return $headerToken;
    }

    $token = $params['_csrf_token'] ?? '';

    return is_string($token) ? $token : '';
}
