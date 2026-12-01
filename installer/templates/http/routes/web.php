<?php

declare(strict_types=1);

use App\Http\Controllers\HomeController;
use Framework\Routing\Router;

return static function (Router $router): void {
    $router->get('/', [HomeController::class, 'index'])->name('home');
};
