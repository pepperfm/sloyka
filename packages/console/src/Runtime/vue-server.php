<?php

declare(strict_types=1);

use Sloyka\Http\HostPolicy;
use Symfony\Component\HttpFoundation\Request;

/* Только для локального PHP CLI server; остальные запросы идут через HTTP kernel. */
$root = dirname($_SERVER['DOCUMENT_ROOT']);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (
    in_array($method, ['GET', 'HEAD'], true)
    && is_string($path)
    && preg_match('~^/build/assets/(?:[A-Za-z0-9_@-]+/)*[A-Za-z0-9_@-][A-Za-z0-9_@.-]*\.(?:js|mjs|css|woff2?|ttf|svg|png|jpe?g|webp)$~D', $path) === 1
) {
    $public = realpath($root . '/public');
    $asset = realpath($root . '/public' . $path);
    if (
        $public !== false
        && $asset === $public . $path
        && is_file($asset)
    ) {
        require_once $root . '/vendor/autoload.php';
        try {
            $request = Request::createFromGlobals();
            $config = require $root . '/config/app.php';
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
require $root . '/public/index.php';
