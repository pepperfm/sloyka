<?php

declare(strict_types=1);

use Framework\Spikes\Fixture\Dispatcher;
use Framework\Spikes\Shared\Http\Effects;
use Symfony\Component\HttpFoundation\Request;

// Локальная SAPI-проба, не production entrypoint.
require __DIR__.'/vendor/autoload.php';

$request = Request::createFromGlobals();
$effects = new Effects();
$identity = $request->headers->get('X-Fixture-Identity') ?? 'A';
$response = (new Dispatcher())->handle($request, $effects, $identity);
$response->headers->set('X-Fixture-Sapi', PHP_SAPI);
$response->send();
