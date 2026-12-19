<?php

declare(strict_types=1);

use App\Response;
use App\Router;

function register_admin_routes(Router $router): void
{
    $router->get('/api/admin/overview', static function (array $params): void {
        json_response(admin_dashboard_controller()->overview());
    });

    $router->post('/api/admin/reauth', static function (array $params): void {
        Response::json(
            admin_dashboard_controller()->reauth($params, request_body_csrf_token($params)),
            null,
            ['Cache-Control' => 'no-store, private'],
        );
    });

    $router->get('/api/admin/reauth', static function (array $params): void {
        json_response(admin_dashboard_controller()->reauthStatus());
    });

    $router->get('/api/admin/users', static function (array $params): void {
        json_response(admin_user_controller()->list($params));
    });

    $router->get('/api/admin/users/{user_id}', static function (array $params): void {
        json_response(admin_user_controller()->show((int) ($params['user_id'] ?? 0)));
    });

    $router->patch('/api/admin/users/{user_id}/role', static function (array $params): void {
        Response::json(
            admin_user_controller()->updateRole(
                (int) ($params['user_id'] ?? 0),
                $params,
                request_body_csrf_token($params),
            ),
            null,
            ['Cache-Control' => 'no-store, private'],
        );
    });

    $router->post('/api/admin/users/{user_id}/revoke-sessions', static function (array $params): void {
        Response::json(
            admin_user_controller()->revokeSessions(
                (int) ($params['user_id'] ?? 0),
                $params,
                request_body_csrf_token($params),
            ),
            null,
            ['Cache-Control' => 'no-store, private'],
        );
    });

    $router->delete('/api/admin/users/{user_id}', static function (array $params): void {
        Response::json(
            admin_user_controller()->destroy(
                (int) ($params['user_id'] ?? 0),
                $params,
                request_body_csrf_token($params),
            ),
            null,
            ['Cache-Control' => 'no-store, private'],
        );
    });

    $router->get('/api/admin/comments', static function (array $params): void {
        json_response(admin_comment_controller()->list($params));
    });

    $router->patch('/api/admin/comments/{comment_id}/status', static function (array $params): void {
        Response::json(
            admin_comment_controller()->updateStatus(
                (int) ($params['comment_id'] ?? 0),
                $params,
                request_body_csrf_token($params),
            ),
            null,
            ['Cache-Control' => 'no-store, private'],
        );
    });

    $router->get('/api/admin/cache/stats', static function (array $params): void {
        json_response(admin_system_controller()->cacheStats());
    });

    $router->post('/api/admin/cache/purge', static function (array $params): void {
        Response::json(
            admin_system_controller()->purgeCache($params, request_body_csrf_token($params)),
            null,
            ['Cache-Control' => 'no-store, private'],
        );
    });

    $router->get('/api/admin/audit', static function (array $params): void {
        json_response(admin_system_controller()->audit($params));
    });

    $router->get('/api/admin/backups', static function (array $params): void {
        json_response(admin_backup_controller()->status());
    });

    $router->post('/api/admin/backups/run', static function (array $params): void {
        Response::json(
            admin_backup_controller()->run($params, request_body_csrf_token($params)),
            null,
            ['Cache-Control' => 'no-store, private'],
        );
    });

    $router->post('/api/admin/backups/cleanup', static function (array $params): void {
        Response::json(
            admin_backup_controller()->cleanup($params, request_body_csrf_token($params)),
            null,
            ['Cache-Control' => 'no-store, private'],
        );
    });

    $router->get('/api/admin/backups/download', static function (array $params): void {
        admin_backup_controller()->download($params);
    });

    $router->post('/api/admin/umami/sso', static function (array $params): void {
        Response::json(
            admin_umami_controller()->sso($params, request_body_csrf_token($params)),
            null,
            ['Cache-Control' => 'no-store, private'],
        );
    });
}
