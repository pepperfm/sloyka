<?php

declare(strict_types=1);

use Framework\Http\HostPolicy;
use Symfony\Component\HttpFoundation\Request;

/* Только для локального PHP CLI server; остальные запросы идут через HTTP kernel. */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (
    in_array($method, ['GET', 'HEAD'], true)
    && is_string($path)
    && preg_match('~^/build/assets/(?:[A-Za-z0-9_@-]+/)*[A-Za-z0-9_@-][A-Za-z0-9_@.-]*\.(?:js|mjs|css|woff2?|ttf|svg|png|jpe?g|webp)$~D', $path) === 1
) {
    $public = realpath(__DIR__ . '/public');
    $asset = realpath(__DIR__ . '/public' . $path);
    if (
        $public !== false
        && $asset === $public . $path
        && is_file($asset)
    ) {
        require_once __DIR__ . '/vendor/autoload.php';
        try {
            $request = Request::createFromGlobals();
            $config = require __DIR__ . '/config/app.php';
            (new HostPolicy($config['allowedHosts']))->validate($request);
            if (
                !$request->headers->has('X-HTTP-METHOD-OVERRIDE')
                && $request->getMethod() === $request->getRealMethod()
            ) {
                return false;
            }
        } catch (\Throwable) {
            /* Отказ обрабатывается обычным entrypoint, с его safe response policy. */
        }
    }
}
require __DIR__ . '/public/index.php';
