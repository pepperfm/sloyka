<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Http\HttpEntrypoint;
use Framework\Http\HttpModule;
use Framework\Routing\RoutingModule;

$example = dirname(__DIR__, 3) . '/examples/minimal-http';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (!in_array($path, ['/number/42', '/number/no', '/number/9999999999999999999999', '/short', '/failure', '/create', '/__test/bootstrap'], true)) {
    require $example . '/public/index.php';

    return;
}

require $example . '/vendor/autoload.php';
HttpEntrypoint::serve(static function () use ($path): Application {
    if ($path === '/__test/bootstrap') {
        throw new \RuntimeException('private bootstrap failure marker');
    }

    return Application::configure(__DIR__)
        ->with(new HttpModule(), new RoutingModule(__DIR__ . '/distribution-routes.php'))
        ->build();
});
