<?php

declare(strict_types=1);

use Doctrine\DBAL\DriverManager;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;

require dirname(__DIR__, 3) . '/vendor/autoload.php';
require dirname(__DIR__, 3) . '/tests/Fixtures/Database/owned-tasks.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new \RuntimeException($message);
    }
}

foreach (['HOST' => 'SOCKET', 'PORT' => 'PORT', 'NAME' => 'NAME', 'USER' => 'USER', 'MARKER' => 'MARKER'] as $source => $target) {
    $value = getenv("M4_DB_$source");
    check(is_string($value), 'Missing owned database configuration');
    putenv("TASKS_DB_$target=$value");
}

$db = DriverManager::getConnection([
    'driver' => 'pdo_pgsql',
    'host' => getenv('M4_DB_HOST'),
    'port' => (int) getenv('M4_DB_PORT'),
    'dbname' => getenv('M4_DB_NAME'),
    'user' => getenv('M4_DB_USER'),
    'password' => getenv('M4_DB_PASSWORD'),
]);

try {
    verifyOwnedTasks($db);
    $hasher = new NativePasswordHasher();
    foreach (['alice', 'bob'] as $id) {
        $db->insert('m5_users', ['id' => $id, 'login' => $id, 'password_hash' => $hasher->hash("fixture-$id")]);
    }
    $db->insert('m5_tasks', ['id' => 1, 'owner_id' => 'alice']);
    $db->insert('m5_tasks', ['id' => 2, 'owner_id' => 'bob']);

    $find = static fn(string $id): array|false => $db->fetchAssociative('SELECT id, login FROM m5_users WHERE id = ?', [$id]);
    $credentials = static fn(string $login): array|false => $db->fetchAssociative('SELECT id, password_hash FROM m5_users WHERE login = ?', [$login]);
    $read = static fn(string $owner, int $id): array|false => $db->fetchAssociative('SELECT id, owner_id, completed FROM m5_tasks WHERE id = ? AND owner_id = ?', [$id, $owner]);
    $complete = static fn(string $owner, int $id): int|string => $db->executeStatement('UPDATE m5_tasks SET completed = TRUE WHERE id = ? AND owner_id = ?', [$id, $owner]);

    $alice = $credentials('alice');
    $bob = $credentials('bob');
    check(is_array($alice) && $hasher->verify($alice['password_hash'], 'fixture-alice'), 'Alice credentials');
    check(is_array($bob) && $hasher->verify($bob['password_hash'], 'fixture-bob'), 'Bob credentials');
    check(!$hasher->verify($bob['password_hash'], 'fixture-alice'), 'Cross-identity credentials');
    check($credentials('missing') === false && $find('missing') === false, 'Missing identity');
    check($find('alice') === ['id' => 'alice', 'login' => 'alice'], 'Identity projection');
    check($read('alice', 2) === false && $read('bob', 1) === false, 'Cross-identity read');
    check((int) $complete('alice', 2) === 0 && (int) $complete('bob', 1) === 0, 'Cross-identity mutation');
    check((int) $complete('alice', 1) === 1, 'Owner mutation');
    check($read('alice', 1)['completed'] === true && $read('bob', 2)['completed'] === false, 'Ownership persistence');
    $db->delete('m5_tasks', ['owner_id' => 'bob']);
    $db->delete('m5_users', ['id' => 'bob']);
    check($find('bob') === false, 'Deleted identity still resolved');

    echo "Two PostgreSQL identities, credential projection and atomic ownership PASS\n";
} finally {
    $db->close();
}
