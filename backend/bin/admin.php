<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/config.php';

use App\Database;
use App\Repository\AdminRepository;

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

$args = array_slice($argv, 1);
$command = $args[0] ?? 'help';

try {
    $pdo = Database::connect();
    $repository = new AdminRepository($pdo);
} catch (Throwable $exception) {
    fail('Не удалось подключиться к базе данных: ' . $exception::class);
}

if ($command === 'help' || $command === '--help' || $command === '-h') {
    fwrite(STDOUT, <<<TEXT
Использование:
  php bin/admin.php grant <email> <moderator|admin>
  php bin/admin.php revoke <email>
  php bin/admin.php list
  php bin/admin.php whoami <email>
TEXT . PHP_EOL);
    exit(0);
}

if ($command === 'list') {
    $statement = $pdo->query(
        "SELECT u.id, u.email, u.display_name, ur.role, ur.granted_at, ur.updated_at
         FROM user_roles ur
         JOIN users u ON u.id = ur.user_id
         ORDER BY ur.role, u.email"
    );
    $rows = $statement->fetchAll();
    if ($rows === []) {
        fwrite(STDOUT, 'Роли не назначены.' . PHP_EOL);
        exit(0);
    }
    foreach ($rows as $row) {
        fwrite(STDOUT, sprintf(
            "%d\t%s\t%s\t%s\n",
            (int) $row['id'],
            $row['role'],
            $row['email'],
            $row['display_name'] ?? '—',
        ));
    }
    exit(0);
}

if ($command === 'whoami') {
    $email = strtolower(trim($args[1] ?? ''));
    if ($email === '') {
        fail('Укажите email.');
    }
    $statement = $pdo->prepare('SELECT id, email FROM users WHERE email = :email');
    $statement->execute(['email' => $email]);
    $user = $statement->fetch();
    if ($user === false) {
        fail('Пользователь не найден.');
    }
    $role = $repository->findRole((int) $user['id']) ?? 'user';
    fwrite(STDOUT, $email . ': ' . $role . PHP_EOL);
    exit(0);
}

if (!in_array($command, ['grant', 'revoke'], true)) {
    fail('Неизвестная команда. Используйте --help.');
}

$email = strtolower(trim($args[1] ?? ''));
if ($email === '') {
    fail('Укажите email.');
}
$statement = $pdo->prepare(
    'SELECT id, email, display_name, email_verified_at FROM users WHERE email = :email'
);
$statement->execute(['email' => $email]);
$user = $statement->fetch();
if ($user === false) {
    fail('Пользователь не найден.');
}
$userId = (int) $user['id'];
$previousRole = $repository->findRole($userId) ?? 'user';

if ($command === 'revoke') {
    if ($previousRole === 'user') {
        fwrite(STDOUT, "У пользователя {$email} уже нет роли." . PHP_EOL);
        exit(0);
    }
    if ($previousRole === 'admin' && $repository->countRole('admin') <= 1) {
        fail('Нельзя снять роль у последнего администратора.');
    }
    $repository->setRole($userId, null, null);
    $repository->recordAudit([
        'actor_user_id' => null,
        'action' => 'cli.role_revoked',
        'entity_type' => 'user',
        'entity_id' => $userId,
        'reason' => null,
        'metadata' => ['from' => $previousRole, 'to' => 'user', 'source' => 'cli'],
        'ip_hash' => null,
    ]);
    fwrite(STDOUT, "Роль снята: {$email} ({$previousRole} → user)" . PHP_EOL);
    exit(0);
}

$role = $args[2] ?? '';
if (!in_array($role, ['moderator', 'admin'], true)) {
    fail('Роль должна быть moderator или admin.');
}
if ($user['email_verified_at'] === null) {
    fail('Нельзя выдать роль пользователю с неподтверждённым email.');
}
if ($previousRole === $role) {
    fwrite(STDOUT, "У пользователя {$email} уже роль {$role}." . PHP_EOL);
    exit(0);
}
$repository->setRole($userId, $role, null);
$repository->recordAudit([
    'actor_user_id' => null,
    'action' => 'cli.role_granted',
    'entity_type' => 'user',
    'entity_id' => $userId,
    'reason' => null,
    'metadata' => ['from' => $previousRole, 'to' => $role, 'source' => 'cli'],
    'ip_hash' => null,
]);
fwrite(STDOUT, "Роль назначена: {$email} ({$previousRole} → {$role})" . PHP_EOL);
