<?php

declare(strict_types=1);

use App\Http\Controllers\HomeController;
use Sloyka\Routing\Router;

return static function (Router $router): void {
    $router->get('/', [HomeController::class, 'index'])->name('home');
};
