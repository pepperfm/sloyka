<?php

declare(strict_types=1);

use Example\Tasks\TaskController;
use Example\Tasks\TaskPageRenderer;
use Example\Tasks\TaskStore;
use Framework\Core\Application;
use Framework\Core\Module;
use Framework\Core\Registration;
use Framework\Frontend\FrontendModule;
use Framework\Frontend\PageRegistry;
use Framework\Frontend\ViteConfig;
use Framework\Http\HttpModule;
use Framework\Routing\RouteRegistry;
use Framework\Routing\RoutingModule;
use Framework\Session\SessionConfig;
use Framework\Session\SessionModule;

use function DI\factory;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$example = dirname(__DIR__, 3) . '/examples/tasks';
$cold = $argv[1] ?? throw new InvalidArgumentException('Missing cold fixture path.');
if (file_exists($cold)) {
    throw new LogicException('Expected nonexistent build/storage root.');
}
$export = ($argv[2] ?? '') === 'export';
$guard = new class () implements Module {
    public function id(): string
    {
        return 'probe-guard';
    }

    /** @return list<string> */
    public function dependencies(): array
    {
        return ['routing', 'frontend', 'session'];
    }

    public function register(Registration $registration): void
    {
        foreach ([TaskController::class, TaskStore::class, TaskPageRenderer::class] as $class) {
            $registration->define($class, factory(static function (): never {
                throw new LogicException('Runtime resolution forbidden.');
            }));
        }
    }
};
$builder = Application::configure($example)->with(
    new HttpModule(),
    new RoutingModule($example . '/routes.php', resultResolver: TaskPageRenderer::class),
    new FrontendModule($export ? __DIR__ . '/contracts/pages.php' : $example . '/pages.php', new ViteConfig($cold . '/build')),
    new SessionModule(new SessionConfig($cold . '/sessions', $cold . '/public')),
    $guard,
);
$declared = $builder->declare();
$routes = $declared->metadataFor('routing', 'routes');
$pages = $declared->metadataFor('frontend', 'pages');
if (count($routes) !== 3 || count($pages) !== 2 || file_exists($cold)) {
    throw new LogicException('Cold declaration mismatch.');
}
if ($export) {
    // Только данные из frozen snapshot. Никакого build/get в export-режиме.
    echo json_encode(['routes' => $routes, 'pages' => $pages], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    return;
}
// Только тестовая контрольная сборка после завершённой declaration.
$app = $builder->build();
if ($app->declarations() !== $declared
    || $app->get(RouteRegistry::class)->metadata() !== $routes
    || $app->get(PageRegistry::class)->metadata() !== $pages
) {
    throw new LogicException('Build and declaration differ.');
}
$actual = require $example . '/bootstrap.php';
if (!$actual instanceof Application
    || $actual->declarations()->metadataFor('routing', 'routes') !== $routes
    || $actual->declarations()->metadataFor('frontend', 'pages') !== $pages
) {
    throw new LogicException('Actual Tasks bootstrap differs.');
}
try {
    $app->get(TaskController::class);
} catch (LogicException $error) {
    if ($error->getMessage() !== 'Runtime resolution forbidden.') {
        throw $error;
    }
    echo 'Cold declaration, runtime metadata and sentinel PASS.' . PHP_EOL;
    return;
}
throw new LogicException('Sentinel was not active.');
