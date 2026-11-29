<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Http\HttpEntrypoint;
use Framework\Http\HttpModule;
use Framework\Routing\RoutingModule;

// Only built assets bypass the PHP HTTP entrypoint, just as on a real web server.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_string($path) && str_starts_with($path, '/build/')) {
    $root = realpath(__DIR__ . '/../frontend/public/build');
    $file = realpath(__DIR__ . '/../frontend/public' . $path);
    if ($root !== false && $file !== false && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file) && in_array(pathinfo($file, PATHINFO_EXTENSION), ['js', 'css', 'woff2', 'svg'], true)) {
        return false;
    }
    http_response_code(404);
    return;
}

require __DIR__ . '/../session/vendor/autoload.php';
if (getenv('M2_ADAPTER') === 'candidate') {
    require __DIR__ . '/../adapter/vendor/autoload.php';
}
require __DIR__ . '/../session/SessionProbe.php';
require __DIR__ . '/../session/RequestTokenStorage.php';
require __DIR__ . '/../session/StackProbe.php';
require __DIR__ . '/../session/TaskInput.php';
require __DIR__ . '/../session/ValidationRequest.php';
require __DIR__ . '/PageDocument.php';
require __DIR__ . '/ThinProtocol.php';
require __DIR__ . '/CandidateProtocol.php';

HttpEntrypoint::serve(static fn (): Application => Application::configure(__DIR__)
    ->with(new HttpModule(middleware: [StackProbe::class]), new RoutingModule(routes: __DIR__ . '/routes.php'))
    ->build(), SessionProbe::handle(...));
