<?php

declare(strict_types=1);

$debug = getenv('SLOYKA_APP_DEBUG');
if ($debug !== false && !in_array($debug, ['0', '1'], true)) {
    throw new \InvalidArgumentException('Invalid SLOYKA_APP_DEBUG: expected 0 or 1.');
}

$storage = getenv('SLOYKA_SESSION_DIR');
if ($storage === false) {
    $storage = dirname(__DIR__) . '/storage/sessions';
}
if (
    !str_starts_with($storage, '/')
    || preg_match('/[\x00-\x1f\x7f;]/', $storage) === 1
    || array_intersect(explode('/', $storage), ['.', '..']) !== []
) {
    throw new \InvalidArgumentException('Invalid SLOYKA_SESSION_DIR.');
}

return [
    'debug' => $debug === '1',
    'sessionDir' => $storage,
    'allowedHosts' => ['localhost', '127.0.0.1', '[::1]'],
];
