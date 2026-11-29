<?php

declare(strict_types=1);

use Framework\Routing\Router;
use Framework\Tests\Contract\Http\LifecycleController;

return static function (Router $router): void {
    $router->get('/identity', [LifecycleController::class, 'show'])->name('identity');
    $router->get('/failure', [LifecycleController::class, 'fail'])->name('failure');
};
