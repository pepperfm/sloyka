<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Framework\Core\Application;
use Framework\Http\HttpEntrypoint;
use Framework\Session\SessionBoundary;
use Framework\Tests\Fixtures\Database\ProbeSlot;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

require dirname(__DIR__) . '/vendor/autoload.php';

$slot = new ProbeSlot(static fn (): Connection => ownedConnection());
$bootstrap = static function () use ($slot): Application {
    static $app = null;

    return $app ??= require dirname(__DIR__) . '/bootstrap.php';
};
HttpEntrypoint::serve(
    $bootstrap,
    static fn (Request $request, Closure $next): Response => $slot->around($bootstrap()->get(SessionBoundary::class), $request, $next),
);
