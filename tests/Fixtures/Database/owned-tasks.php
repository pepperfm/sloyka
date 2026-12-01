<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;

/* Только тестовый guard; реальные runtime config и API остаются обычными. */
function verifyOwnedTasks(Connection $db): void
{
    $host = getenv('TASKS_DB_SOCKET');
    $port = getenv('TASKS_DB_PORT');
    $marker = getenv('TASKS_DB_MARKER');
    if (!is_string($host) || preg_match('~^/(?:private/)?tmp/m4-pg-[a-zA-Z0-9_-]+/sock$~D', $host) !== 1 || !is_dir($host)
        || !is_string($port) || !ctype_digit($port) || (int) $port < 1024 || (int) $port > 65535
        || getenv('TASKS_DB_NAME') !== 'framework' || getenv('TASKS_DB_USER') !== 'framework_runtime'
        || !is_string($marker) || preg_match('/^[a-f0-9]{32}$/D', $marker) !== 1
        || $db->fetchNumeric('SELECT current_database(), current_user, marker FROM runner_guard.identity') !== ['framework', 'framework_runtime', $marker]
    ) {
        throw new \LogicException('Expected owned Tasks database.');
    }
}
