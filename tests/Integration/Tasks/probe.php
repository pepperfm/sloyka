<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Example\Tasks\CreateTaskInput;
use Example\Tasks\TaskApplication;
use Example\Tasks\TaskStore;
use Sloyka\Database\Connection\ConnectionLifecycle;

$root = $argv[1] ?? throw new \LogicException('Missing Tasks root.');
require $root . '/vendor/autoload.php';
require dirname(__DIR__, 2) . '/Fixtures/Database/owned-tasks.php';

function check(bool $valid, string $reason): void
{
    if (!$valid) {
        throw new \LogicException($reason);
    }
}

function input(string $title): CreateTaskInput
{
    $input = CreateTaskInput::validate($title);

    return $input instanceof CreateTaskInput ? $input : throw new \LogicException('Invalid fixture input.');
}

$app = TaskApplication::configure($root)->build();
try {
    $db = $app->get(Connection::class);
    verifyOwnedTasks($db);
    $store = $app->get(TaskStore::class);
    $rows = $store->all();
    check(count($rows) === 20, 'Expected 20 profile rows.');
    foreach ($rows as $offset => $task) {
        $id = $offset + 1;
        check($task->id === $id && $task->title === sprintf('Task %02d', $id)
            && $task->completed === ($id % 3 === 0)
            && $task->created_at === sprintf('2026-01-01T00:%02d:00Z', $offset), 'Fixture mismatch.');
    }
    check($store->find(0) === null && $store->find(9007199254740992) === null && $store->find(999) === null, 'Invalid id accepted.');
    $literal = "Robert'); DROP TABLE tasks;--";
    $created = $store->create(input($literal));
    check($created->id === 21 && $created->title === $literal && !$created->completed, 'INSERT mapping failed.');
    for ($attempt = 0; $attempt < 2; $attempt++) {
        check($store->complete(21), 'Completion contract.');
    }
    check(!$store->complete(999), 'Missing completion accepted.');
    check($store->find(21)?->completed === true, 'Completion not persisted.');
    $store->create(input(str_repeat('😀', 120)));
    $store->create(input("\u{00A0}\u{2003}Hello\u{3000}"));
    check($store->find(23)?->title === 'Hello', 'Unicode normalization.');
    $db->beginTransaction();
    try {
        $db->executeStatement("INSERT INTO tasks(id, title, completed, created_at) VALUES (9007199254740991, 'Max safe id', TRUE, TIMESTAMPTZ '2026-01-01 03:00:00+03')");
        $max = $store->find(9007199254740991);
        check($max !== null && $max->id === 9007199254740991 && $max->completed
            && $max->created_at === '2026-01-01T00:00:00Z', 'Max safe id / timezone mapping failed.');
    } finally {
        $db->rollBack();
    }
    check($store->find(9007199254740991) === null, 'Max safe fixture leaked.');
    $db->beginTransaction();
    try {
        $store->create(input('rollback first'));
        $store->create(input('rollback second'));
        throw new \DomainException('Intentional failure.');
    } catch (\DomainException $error) {
        check($error->getMessage() === 'Intentional failure.' && count($store->all()) === 25, 'Expected writes before rollback.');
    } finally {
        $db->rollBack();
    }
    check(count($store->all()) === 23, 'Rollback did not restore rows.');
    try {
        $db->transactional(static function (Connection $connection): void {
            $connection->executeStatement("INSERT INTO tasks(title) VALUES ('')");
        });
        throw new \LogicException('SQL constraint did not fail.');
    } catch (DriverException $error) {
        check($error->getSQLState() === '23514', 'Wrong SQLSTATE.');
    }
    check(count($store->all()) === 23, 'Transaction unusable after failure.');
} finally {
    $app->get(ConnectionLifecycle::class)->close();
}
$restarted = TaskApplication::configure($root)->build();
try {
    $store = $restarted->get(TaskStore::class);
    check(count($store->all()) === 23 && $store->find(21)?->completed === true, 'Independent graph lost data.');
} finally {
    $restarted->get(ConnectionLifecycle::class)->close();
}
echo "Profile A 20 rows, typed mapping, SQL literal, Unicode, completion, transaction rollback, recovery and restart PASS\n";
