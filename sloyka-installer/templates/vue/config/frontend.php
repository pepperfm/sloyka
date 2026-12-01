<?php

declare(strict_types=1);

use Sloyka\Frontend\Vite\ViteConfig;

$origin = getenv('SLOYKA_VITE_ORIGIN');
if (
    $origin !== false
    && (
        preg_match('~^http://(?:localhost|127\.0\.0\.1|\[::1\]):([1-9][0-9]{0,4})$~D', $origin, $match) !== 1
        || (int) $match[1] > 65535
    )
) {
    throw new \InvalidArgumentException('Invalid SLOYKA_VITE_ORIGIN.');
}

return new ViteConfig(dirname(__DIR__) . '/public/build', entry: 'resources/js/app.ts', devOrigin: $origin === false ? null : $origin);
