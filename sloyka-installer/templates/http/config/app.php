<?php

declare(strict_types=1);

$debug = getenv('SLOYKA_APP_DEBUG');
if ($debug !== false && !in_array($debug, ['0', '1'], true)) {
    throw new \InvalidArgumentException('Invalid SLOYKA_APP_DEBUG: expected 0 or 1.');
}

return [
    'debug' => $debug === '1',
    'allowedHosts' => ['localhost', '127.0.0.1', '[::1]'],
];
