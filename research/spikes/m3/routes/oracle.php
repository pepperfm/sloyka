<?php

declare(strict_types=1);

use DI\Container;
use Framework\Http\HostPolicy;
use Framework\Routing\ArgumentValueResolver;
use Framework\Routing\RouteCollectionFactory;
use Framework\Routing\Router;
use Framework\Routing\UrlGenerator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

final class SlugController
{
    public function show(string $slug): string
    {
        throw new LogicException('Controller must not run.');
    }
}

/**
 * @param array<array-key, mixed> $route
 * @return array{method: string, path: string, params: stdClass}
 */
function exportRoute(array $route): array
{
    $name = $route['name'] ?? null;
    $path = $route['path'] ?? null;
    $method = $route['method'] ?? null;
    $variables = $route['parameters'] ?? null;
    $constraints = $route['constraints'] ?? null;
    $handler = $route['handler'] ?? null;
    if (!is_string($name) || !is_string($path) || !is_string($method)
        || !in_array($method, ['GET', 'POST'], true)
        || !is_array($variables) || !is_array($constraints)
        || !is_array($handler) || !is_string($handler[0] ?? null) || !is_string($handler[1] ?? null)
    ) {
        throw new LogicException('Unsupported route metadata.');
    }
    if (preg_match('~^/(?:[A-Za-z0-9_-]+|\{[A-Za-z][A-Za-z0-9_]*\})(?:/(?:[A-Za-z0-9_-]+|\{[A-Za-z][A-Za-z0-9_]*\}))*$~D', $path) !== 1 && $path !== '/') {
        throw new LogicException('Unsafe literal path: ' . $name);
    }
    $types = [];
    $reflection = new ReflectionMethod($handler[0], $handler[1]);
    foreach ($reflection->getParameters() as $parameter) {
        $key = $parameter->getName();
        if (!in_array($key, $variables, true)) {
            continue;
        }
        $type = $parameter->getType();
        if (!$type instanceof ReflectionNamedType || $type->allowsNull() || $parameter->isOptional()) {
            throw new LogicException('Unsupported parameter: ' . $key);
        }
        $types[$key] = match ([$type->getName(), $constraints[$key] ?? null]) {
            ['int', '[1-9][0-9]*'] => 'positiveInt',
            ['string', '[A-Za-z0-9_-]+'] => 'asciiSlug',
            default => throw new LogicException('Unsupported constraint/type: ' . $key),
        };
    }
    if (array_keys($types) !== $variables) {
        throw new LogicException('Missing handler parameter.');
    }
    return ['method' => $method, 'path' => $path, 'params' => (object) $types];
}


/**
 * @return list<array<array-key, mixed>>
 */
function coldRoutes(string $snapshot): array
{
    $json = file_get_contents($snapshot);
    if ($json === false) {
        throw new LogicException('Missing cold snapshot.');
    }
    $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($data) || !is_array($data['routes'] ?? null) || !array_is_list($data['routes'])) {
        throw new LogicException('Invalid cold routes.');
    }
    $routes = [];
    foreach ($data['routes'] as $route) {
        if (!is_array($route)) {
            throw new LogicException('Invalid cold route.');
        }
        $routes[] = $route;
    }
    return $routes;
}

$snapshot = $argv[1] ?? throw new InvalidArgumentException('Missing cold snapshot.');
$coldRoutes = coldRoutes($snapshot);
$coldExports = [];
foreach ($coldRoutes as $route) {
    $name = $route['name'] ?? null;
    if (!is_string($name) || !in_array($name, ['tasks.index', 'tasks.show', 'tasks.store'], true) || isset($coldExports[$name])) {
        throw new LogicException('Unexpected cold route.');
    }
    $coldExports[$name] = exportRoute($route);
}
if (array_keys($coldExports) !== ['tasks.index', 'tasks.show', 'tasks.store']) {
    throw new LogicException('Missing cold route.');
}
// Pure cold generation finishes before constructing the native parity oracle.
if (($argv[2] ?? '') === 'export') {
    echo 'export const coldRouteData = ' . json_encode($coldExports, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . " as const;\n";
    return;
}

$router = new Router();
(require dirname(__DIR__, 4) . '/examples/tasks/routes.php')($router);
$router->get('/probe/{slug}', [SlugController::class, 'show'])->where('slug', '[A-Za-z0-9_-]+')->name('probe.slug');
$router->get('/excluded/{slug}', static fn (string $slug): string => $slug)->where('slug', '.+')->name('excluded.closure');
$registry = $router->freeze();
$metadata = $registry->metadata();
if ($coldRoutes !== array_slice($metadata, 0, 3)) {
    throw new LogicException('Cold routes differ from native registry.');
}
$selected = [...$coldRoutes, ...array_slice($metadata, 3)];
$urls = new UrlGenerator($registry, new HostPolicy(['localhost']));
$resolver = new ArgumentValueResolver(new Container(), []);
$exports = [];
$cases = [];
$allowlist = ['tasks.index', 'tasks.show', 'tasks.store', 'probe.slug'];


foreach ($selected as $route) {
    if (!is_string($route['name'] ?? null) || !in_array($route['name'], $allowlist, true)) {
        continue;
    }
    $name = $route['name'];
    $exports[$name] = $export = $coldExports[$name] ?? exportRoute($route);
    $types = (array) $export['params'];
    $method = $export['method'];
    $samples = match ($name) {
        'tasks.show' => [['id' => 1], ['id' => 42], ['id' => 9007199254740991]],
        'probe.slug' => [['slug' => 'A_z-09'], ['slug' => 'abc']],
        default => [[]],
    };
    foreach ($samples as $params) {
        $url = $urls->generate($name, $params);
        $request = Request::create($url, $method);
        $context = new RequestContext();
        $context->setMethod($method);
        $matched = (new UrlMatcher(RouteCollectionFactory::create($registry), $context))->match($request->getPathInfo());
        if (($matched['_route'] ?? null) !== $name) {
            throw new LogicException('Native match differs: ' . $url);
        }
        $raw = [];
        foreach ($types as $key => $type) {
            $value = $matched[$key] ?? null;
            if (!is_string($value)) {
                throw new LogicException('Missing native argument.');
            }
            $raw[$key] = $value;
        }
        $resolver->enter($request, $raw);
        try {
            foreach ($types as $key => $type) {
                $values = $resolver->resolve($request, new ArgumentMetadata($key, $type === 'positiveInt' ? 'int' : 'string', false, false, null));
                if (!array_key_exists($key, $params) || iterator_to_array($values) !== [$params[$key]]) {
                    throw new LogicException('Argument resolver mismatch.');
                }
            }
        } finally {
            $resolver->leave($request);
        }
        $cases[] = [$name, (object) $params, $url];
    }
}

/** @param array<string, mixed> $params */
function nativeRejects(UrlGenerator $urls, string $name, array $params): void
{
    try {
        $urls->generate($name, $params);
    } catch (\Symfony\Component\Routing\Exception\ExceptionInterface) {
        return;
    }
    throw new LogicException('Native route unexpectedly accepted: ' . $name);
}

nativeRejects($urls, 'unknown.route', []);
nativeRejects($urls, 'tasks.show', []);
if ($urls->generate('tasks.index', ['extra' => 'x']) !== '/tasks?extra=x') {
    throw new LogicException('Unexpected native query behavior.');
}
foreach (['', 'a b', 'é', '%', '/', '\\', '.', '..', '?', '#', '%2F', 'a/b'] as $slug) {
    nativeRejects($urls, 'probe.slug', ['slug' => $slug]);
}
foreach ([0, -1, '01', '1e3'] as $id) {
    nativeRejects($urls, 'tasks.show', ['id' => $id]);
}
// PHP URL generation accepts integers wider than JS; the browser helper must reject these.
foreach ([9007199254740992, PHP_INT_MAX, '9223372036854775808'] as $id) {
    if ($urls->generate('tasks.show', ['id' => $id]) !== '/tasks/' . $id) {
        throw new LogicException('Unexpected PHP wide integer URL.');
    }
}
$overflow = '9223372036854775808';
$request = Request::create('/tasks/' . $overflow);
$resolver->enter($request, ['id' => $overflow]);
try {
    try {
        iterator_to_array($resolver->resolve($request, new ArgumentMetadata('id', 'int', false, false, null)));
        throw new RuntimeException('Out-of-range native integer resolved.');
    } catch (\Framework\Http\InputError $error) {
        if ($error->getMessage() !== 'Invalid integer route parameter.') {
            throw $error;
        }
    }
} finally {
    $resolver->leave($request);
}
foreach (['/x/../tasks', '//outside.test', '/%2F', '/x/./tasks', '/x?y', '/x#y', '/x\\y', "/x\n"] as $path) {
    $unsafe = $metadata[0];
    $unsafe['path'] = $path;
    try {
        exportRoute($unsafe);
    } catch (LogicException $error) {
        if (!str_contains($error->getMessage(), 'Unsafe literal path')) {
            throw $error;
        }
        continue;
    }
    throw new LogicException('Unsafe literal metadata accepted.');
}
try {
    exportRoute($metadata[4]);
    throw new RuntimeException('Closure route exported.');
} catch (LogicException $error) {
    if (!str_contains($error->getMessage(), 'Unsupported route metadata')) {
        throw $error;
    }
}
if (count($metadata) !== count($exports) + 1 || array_keys($exports) !== $allowlist) {
    throw new LogicException('Metadata mismatch.');
}
echo 'export const routeData = ' . json_encode($exports, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . " as const;\n";
echo 'export const oracle = ' . json_encode($cases, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . " as const;\n";
