<?php

declare(strict_types=1);

namespace Sloyka\Types;

/* Named routes из frozen metadata, только доказанный root-relative профиль. */
final class RouteGenerator
{
    /** @param array<string, array<array-key, mixed>> $routes */
    public function generate(array $routes): string
    {
        $data = [];
        $paths = [];
        foreach ($routes as $name => $metadata) {
            $spec = $this->spec($name, $metadata);
            $key = $spec['method'] . ' ' . $spec['path'];
            if (isset($paths[$key])) {
                throw new \LogicException('Duplicate exported route: ' . $name);
            }
            $paths[$key] = true;
            $data[$name] = $spec;
        }
        $template = file_get_contents(__DIR__ . '/route-helper.ts');
        if ($template === false) {
            throw new \LogicException('Missing route helper template.');
        }
        $json = json_encode((object) $data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        return 'const routeData = ' . $json . " as const;\n\n" . $template;
    }

    /**
     * @param array<array-key, mixed> $metadata
     *
     * @return array{method: string, path: string, params: \stdClass}
     */
    private function spec(string $name, array $metadata): array
    {
        $path = $metadata['path'] ?? null;
        $method = $metadata['method'] ?? null;
        $handler = $metadata['handler'] ?? null;
        $variables = $metadata['parameters'] ?? null;
        $constraints = $metadata['constraints'] ?? null;
        if (
            preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/D', $name) !== 1
            || in_array($name, ['constructor', 'prototype'], true)
            || !is_string($path)
            || !is_string($method)
            || !in_array($method, ['GET', 'POST'], true)
            || !is_array($handler)
            || !is_string($handler[0] ?? null)
            || !is_string($handler[1] ?? null)
            || !is_array($variables)
            || !array_is_list($variables)
            || !is_array($constraints)
        ) {
            throw new \LogicException('Unsupported route metadata: ' . $name);
        }
        if (
            $path !== '/'
            && preg_match('~^/(?:[A-Za-z0-9_-]+|\{[A-Za-z][A-Za-z0-9_]*\})(?:/(?:[A-Za-z0-9_-]+|\{[A-Za-z][A-Za-z0-9_]*\}))*$~D', $path) !== 1
        ) {
            throw new \LogicException('Unsafe literal path: ' . $name);
        }
        preg_match_all('/\{([A-Za-z][A-Za-z0-9_]*)\}/', $path, $matches);
        if ($matches[1] !== $variables || count($variables) !== count(array_unique($matches[1]))) {
            throw new \LogicException('Route parameter metadata mismatch: ' . $name);
        }
        $reflection = new \ReflectionMethod($handler[0], $handler[1]);
        if (!$reflection->isPublic()) {
            throw new \LogicException('Unsupported handler: ' . $name);
        }
        $types = [];
        foreach ($reflection->getParameters() as $parameter) {
            $key = $parameter->getName();
            if (!in_array($key, $variables, true)) {
                continue;
            }
            $type = $parameter->getType();
            if (
                !$type instanceof \ReflectionNamedType
                || $type->allowsNull()
                || $parameter->isOptional()
                || $parameter->isVariadic()
                || $parameter->isPassedByReference()
            ) {
                throw new \LogicException('Unsupported parameter: ' . $name . ':' . $key);
            }
            $types[$key] = match ([$type->getName(), $constraints[$key] ?? null]) {
                ['int', '[1-9][0-9]*'] => 'positiveInt',
                ['string', '[A-Za-z0-9_-]+'] => 'asciiSlug',
                default => throw new \LogicException('Unsupported constraint/type: ' . $name . ':' . $key),
            };
        }
        if (count($types) !== count($variables)) {
            throw new \LogicException('Missing handler parameter: ' . $name);
        }
        return ['method' => $method, 'path' => $path, 'params' => (object) $types];
    }
}
