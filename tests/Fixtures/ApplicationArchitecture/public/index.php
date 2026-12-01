<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Http\HttpEntrypoint;

require dirname(__DIR__, 4) . '/vendor/autoload.php';
require dirname(__DIR__) . '/autoload.php';

HttpEntrypoint::serve(static function (): Application {
    $builder = require dirname(__DIR__) . '/bootstrap/app.php';

    return $builder->build();
});
