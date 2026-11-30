<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Http\HttpModule;
use Framework\Routing\RoutingModule;

return Application::configure(__DIR__)
    ->with(
        new HttpModule(allowedHosts: ['localhost', '127.0.0.1', '[::1]']),
        new RoutingModule(routes: __DIR__ . '/routes.php'),
    )
    ->build();
