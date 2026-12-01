<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Http\HttpEntrypoint;

require dirname(__DIR__) . '/vendor/autoload.php';

HttpEntrypoint::serve(static fn (): Application => (require dirname(__DIR__) . '/bootstrap/app.php')->build());
