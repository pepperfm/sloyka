<?php

declare(strict_types=1);

use App\TaskPageRenderer;
use Sloyka\Core\Application;
use Sloyka\Database\DatabaseModule;
use Sloyka\Frontend\FrontendModule;
use Sloyka\Http\Diagnostics\DiagnosticPolicy;
use Sloyka\Http\HttpModule;
use Sloyka\Routing\RoutingModule;
use Sloyka\Session\Lifecycle\SessionConfig;
use Sloyka\Session\SessionModule;

$root = dirname(__DIR__);
$config ??= require $root . '/config/app.php';
$diagnostics ??= new DiagnosticPolicy($root, enabled: $config['debug']);

return Application::configure($root)->with(
    new HttpModule(allowedHosts: $config['allowedHosts'], diagnostics: $diagnostics),
    new DatabaseModule(static fn() => (require $root . '/config/database.php')()),
    new RoutingModule($root . '/routes/web.php', resultResolver: TaskPageRenderer::class),
    new FrontendModule($root . '/routes/pages.php', require $root . '/config/frontend.php'),
    new SessionModule(new SessionConfig($config['sessionDir'], $root . '/public', cookieName: 'SLOYKASID')),
);
