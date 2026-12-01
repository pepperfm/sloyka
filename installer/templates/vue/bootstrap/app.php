<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Database\DatabaseModule;
use Framework\Frontend\FrontendModule;
use Framework\Frontend\InertiaRenderer;
use Framework\Http\HttpModule;
use Framework\Routing\RoutingModule;
use Framework\Session\SessionConfig;
use Framework\Session\SessionModule;

$root = dirname(__DIR__);
$config = require $root . '/config/app.php';

return Application::configure($root)->with(
    new HttpModule(allowedHosts: $config['allowedHosts']),
    new DatabaseModule(static fn () => (require $root . '/config/database.php')()),
    new RoutingModule($root . '/routes/web.php', resultResolver: InertiaRenderer::class),
    new FrontendModule($root . '/routes/pages.php', require $root . '/config/frontend.php'),
    new SessionModule(new SessionConfig($config['sessionDir'], $root . '/public', cookieName: 'SLOYKASID')),
);
