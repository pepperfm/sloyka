<?php

declare(strict_types=1);

use Sloyka\Core\Application;
use Sloyka\Http\Diagnostics\DiagnosticPolicy;
use Sloyka\Http\HttpModule;
use Sloyka\Routing\RoutingModule;

$root = dirname(__DIR__);
/* SAPI supplies its already validated config/policy; typegen uses the same composition standalone. */
$config ??= require "$root/config/app.php";
$diagnostics ??= new DiagnosticPolicy($root, enabled: $config['debug']);

return Application::configure($root)
    ->with(
        new HttpModule(allowedHosts: $config['allowedHosts'], diagnostics: $diagnostics),
        new RoutingModule(routes: "$root/routes/web.php"),
    );
