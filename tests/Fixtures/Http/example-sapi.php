<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Http\HttpEntrypoint;

$example = dirname(__DIR__, 3) . '/examples/minimal-http';
if (($_SERVER['REQUEST_URI'] ?? '') === '/__test/failure') {
    require $example . '/vendor/autoload.php';
    HttpEntrypoint::serve(static function (): Application {
        throw new \RuntimeException('private example bootstrap detail');
    });

    return;
}

require $example . '/public/index.php';
