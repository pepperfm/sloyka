<?php

declare(strict_types=1);

use Framework\Spikes\Shared\Http\Routes;

$variant = $argv[1] ?? '';
if (!in_array($variant, ['thin', 'kernel'], true)) {
    throw new InvalidArgumentException('Expected thin or kernel');
}

require __DIR__.'/'.$variant.'/vendor/autoload.php';

// Guard: the metadata path must not even autoload a runtime container or controller.
$guard = static function (string $class): void {
    if (
        str_starts_with($class, 'DI\\')
        || str_starts_with($class, 'Framework\\Spikes\\Shared\\Di\\')
        || str_starts_with($class, 'Framework\\Spikes\\Fixture\\')
        || in_array($class, [
            'Framework\\Spikes\\Shared\\Http\\Controller',
            'Framework\\Spikes\\Shared\\Http\\FixtureGraph',
            'Framework\\Spikes\\Shared\\Http\\Effects',
        ], true)
    ) {
        throw new LogicException('Runtime class during metadata registration: '.$class);
    }
};
spl_autoload_register($guard, true, true);
foreach (get_declared_classes() as $class) {
    $guard($class);
}

$metadata = [];
foreach (Routes::build()->all() as $name => $route) {
    $handler = $route->getDefault('_controller');
    if (!$handler instanceof Closure && !(is_array($handler) && count($handler) === 2)) {
        throw new LogicException('Invalid declarative handler');
    }
    $metadata[$name] = [
        'path' => $route->getPath(),
        'methods' => $route->getMethods(),
        'variables' => $route->compile()->getPathVariables(),
        'requirements' => $route->getRequirements(),
        'handler' => $handler instanceof Closure ? 'closure' : $handler,
    ];
}
foreach (get_declared_classes() as $class) {
    $guard($class);
}
if (
    count($metadata) !== 15
    || $metadata['number']['variables'] !== ['id']
    || $metadata['tasks']['methods'] !== ['POST']
    || $metadata['health']['handler'] !== 'closure'
) {
    throw new LogicException('Unexpected route metadata');
}
echo json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
