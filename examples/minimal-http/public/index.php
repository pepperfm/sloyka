<?php

declare(strict_types=1);

use Sloyka\Core\Application;
use Sloyka\Http\HttpEntrypoint;

require dirname(__DIR__) . '/vendor/autoload.php';

HttpEntrypoint::serve(static fn (): Application => require dirname(__DIR__) . '/bootstrap.php');
