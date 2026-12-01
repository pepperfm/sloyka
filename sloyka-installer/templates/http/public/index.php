<?php

declare(strict_types=1);

use Sloyka\Core\Application;
use Sloyka\Http\Diagnostics\DiagnosticPolicy;
use Sloyka\Http\HttpEntrypoint;

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
$config = null;
$diagnostics = null;
HttpEntrypoint::serve(
    static function () use ($root, &$config, &$diagnostics): Application {
        return (require "$root/bootstrap/app.php")->build();
    },
    diagnostics: static function () use ($root, &$config, &$diagnostics): DiagnosticPolicy {
        $config = require "$root/config/app.php";

        return $diagnostics = new DiagnosticPolicy($root, enabled: $config['debug']);
    },
);
