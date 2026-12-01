<?php

declare(strict_types=1);

use Sloyka\Core\Application;
use Sloyka\Http\HttpModule;
use Sloyka\Routing\RoutingModule;

return Application::configure(__DIR__)
    ->with(
        new HttpModule(allowedHosts: ['localhost', '127.0.0.1', '[::1]']),
        new RoutingModule(routes: __DIR__ . '/routes.php'),
    )
    ->build();
