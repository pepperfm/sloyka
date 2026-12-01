<?php

declare(strict_types=1);

use Sloyka\Core\Application;
use Sloyka\Frontend\FrontendModule;
use Sloyka\Frontend\Inertia\InertiaRenderer;
use Sloyka\Frontend\Vite\ViteConfig;
use Sloyka\Http\HttpEntrypoint;
use Sloyka\Http\HttpModule;
use Sloyka\Routing\RoutingModule;
use Symfony\Component\HttpFoundation\Request;

require __DIR__ . '/vendor/autoload.php';

$build = $argv[1] ?? throw new \RuntimeException('Expected prebuilt assets.');
$entry = Application::configure(__DIR__)->with(
    new HttpModule(),
    new RoutingModule(__DIR__ . '/routes.php', resultResolver: InertiaRenderer::class),
    new FrontendModule(__DIR__ . '/pages.php', new ViteConfig($build)),
)->build()->get(HttpEntrypoint::class);

$html = $entry->handle(Request::create('/'));
$version = hash_file('sha256', $build . '/.vite/manifest.json');
$json = $entry->handle(Request::create('/', server: [
    'HTTP_X_INERTIA' => 'true',
    'HTTP_X_INERTIA_VERSION' => $version,
]));
$page = json_decode((string) $json->getContent(), true, flags: JSON_THROW_ON_ERROR);
if ($html->getStatusCode() !== 200 || !str_contains((string) $html->getContent(), 'ReadOnly\/Index')
    || $json->getStatusCode() !== 200 || $json->headers->get('X-Inertia') !== 'true'
    || $html->headers->has('Set-Cookie') || $json->headers->has('Set-Cookie')
    || !is_array($page) || ($page['component'] ?? null) !== 'ReadOnly/Index'
    || ($page['props'] ?? null) !== ['title' => 'Read-only', 'errors' => []]
    || ($page['version'] ?? null) !== $version
) {
    throw new \RuntimeException('Read-only frontend contract failed.');
}

foreach ([Application::class, HttpEntrypoint::class, RoutingModule::class, InertiaRenderer::class] as $class) {
    $source = new \ReflectionClass($class)->getFileName();
    $vendor = realpath(__DIR__ . '/vendor');
    if ($source === false || $vendor === false || !str_starts_with($source, $vendor . DIRECTORY_SEPARATOR)) {
        throw new \RuntimeException('Unexpected autoload source: ' . $class);
    }
}
foreach (['Sloyka\Session\SessionModule', 'Symfony\Component\Validator\Validation', 'Symfony\Component\Security\Csrf\CsrfTokenManager', 'PHPUnit\Framework\TestCase', 'Doctrine\DBAL\Connection', 'Sloyka\Database\DatabaseModule'] as $class) {
    if (class_exists($class)) {
        throw new \RuntimeException('Unexpected optional class: ' . $class);
    }
}
echo "Frontend-only HTML/JSON, no session/cookie/validation and consumer autoload PASS\n";
