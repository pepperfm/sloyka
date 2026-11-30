<?php

declare(strict_types=1);

use Framework\Routing\Router;
use Framework\Tests\Fixtures\Types\SlugController;

return static function (Router $router): void {
    (require __DIR__ . '/task-routes.php')($router);
    $router->get('/probe/{slug}', [SlugController::class, 'show'])->where('slug', '[A-Za-z0-9_-]+')->name('probe.slug');
    $router->get('/excluded/{slug}', static fn (string $slug): string => $slug)->where('slug', '.+')->name('probe.closure');
};
