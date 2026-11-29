<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Http\HttpEntrypoint;
use Framework\Http\HttpModule;
use Framework\Routing\RoutingModule;

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/SessionProbe.php';
require dirname(__DIR__) . '/RequestTokenStorage.php';

HttpEntrypoint::serve(static fn (): Application => Application::configure(dirname(__DIR__))
    ->with(
        new HttpModule(),
        new RoutingModule(routes: dirname(__DIR__) . '/routes.php'),
    )
    ->build(), SessionProbe::handle(...));
