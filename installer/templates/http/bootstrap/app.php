<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Http\HttpModule;
use Framework\Routing\RoutingModule;

$root = dirname(__DIR__);
$config = require $root . '/config/app.php';

return Application::configure($root)
    ->with(
        new HttpModule(allowedHosts: $config['allowedHosts']),
        new RoutingModule(routes: $root . '/routes/web.php'),
    );
