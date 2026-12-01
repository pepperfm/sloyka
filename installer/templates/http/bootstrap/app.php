<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Http\DiagnosticPolicy;
use Framework\Http\HttpModule;
use Framework\Routing\RoutingModule;

$root = dirname(__DIR__);
/* SAPI supplies its already validated config/policy; typegen uses the same composition standalone. */
$config ??= require $root . '/config/app.php';
$diagnostics ??= new DiagnosticPolicy($root, enabled: $config['debug']);

return Application::configure($root)
    ->with(
        new HttpModule(allowedHosts: $config['allowedHosts'], diagnostics: $diagnostics),
        new RoutingModule(routes: $root . '/routes/web.php'),
    );
