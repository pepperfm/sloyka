<?php

declare(strict_types=1);

use Sloyka\Core\Application;
use Sloyka\Http\Diagnostics\DiagnosticPolicy;
use Sloyka\Http\HttpEntrypoint;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
$app = null;
$config = null;
$diagnostics = null;
HttpEntrypoint::serve(
    static function () use ($root, &$app, &$config, &$diagnostics): Application {
        return $app = (require "$root/bootstrap/app.php")->build();
    },
    static function (Request $request, \Closure $next) use ($root, &$app): Response {
        if (!$app instanceof Application) {
            throw new \LogicException('Application is not initialized.');
        }

        return (require "$root/bootstrap/request.php")($app, $request, $next);
    },
    diagnostics: static function () use ($root, &$config, &$diagnostics): DiagnosticPolicy {
        $config = require "$root/config/app.php";

        return $diagnostics = new DiagnosticPolicy($root, enabled: $config['debug']);
    },
);
