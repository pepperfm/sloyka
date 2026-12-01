<?php

declare(strict_types=1);

use Sloyka\Auth\Throttle\LoginThrottle;
use Sloyka\Auth\Throttle\LoginThrottleConfig;
use Sloyka\Http\Transport\RequestTransport;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$directory = $argv[1] ?? throw new \LogicException('Missing directory.');
$operation = $argv[2] ?? throw new \LogicException('Missing operation.');
$config = new LoginThrottleConfig("$directory/limits", "$directory/public", addressLimit: (int) ($argv[4] ?? 100), loginLimit: 3, windowSeconds: 30);

try {
    if ($operation === 'config') {
        $config->storagePath();
        echo "accepted\n";
        exit(0);
    }
    $transport = new RequestTransport();
    $request = Request::create('/login', 'POST', server: ['REMOTE_ADDR' => '127.0.0.1']);
    $transport->enter($request);
    try {
        $retry = new LoginThrottle($config, $transport)->retryAfter($request, $argv[3] ?? 'fixture');
        echo $retry === null ? "accepted\n" : "throttled\n";
    } finally {
        $transport->leave($request);
    }
} catch (\Throwable) {
    echo "rejected\n";
}
