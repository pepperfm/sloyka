<?php

declare(strict_types=1);

namespace Sloyka\Types\Exports;

use Sloyka\Core\Composition\Declarations;
use Sloyka\Core\Arrayable;

/*
 * Выбор из замороженной metadata, без создания runtime container.
 */
final readonly class DeclarationExports
{
    /**
     * @param array<class-string, string> $types
     * @param array<string, array{type: string, csrf: bool}> $pages
     * @param array<string, array<array-key, mixed>> $routes
     */
    private function __construct(public array $types, public array $pages, public array $routes)
    {
    }

    /**
     * @throws \ReflectionException
     */
    public static function select(Declarations $snapshot, ExportSelection $selection): self
    {
        $types = [];
        foreach ($selection->types as $type) {
            if (!class_exists($type['class'])) {
                throw new \InvalidArgumentException('Unknown type export: ' . $type['class']);
            }
            $class = new \ReflectionClass($type['class'])->getName();
            if (isset($types[$class])) {
                throw new \InvalidArgumentException("Duplicate canonical type export: $class");
            }
            $types[$class] = $type['name'];
        }
        $pages = [];
        $declaredPages = self::index($snapshot->metadataFor('frontend', 'pages'), 'component');
        foreach ($declaredPages as $metadata) {
            $class = $metadata['propsClass'] ?? null;
            if (is_string($class) && is_subclass_of($class, Arrayable::class) && isset($types[$class])) {
                self::assertPageProperties($class);
            }
        }
        foreach ($selection->pages as $page) {
            $component = $page['component'];
            $metadata = $declaredPages[$component] ?? throw new \InvalidArgumentException("Unknown page: $component");
            $class = $metadata['propsClass'] ?? null;
            if (!is_string($class) || !is_subclass_of($class, Arrayable::class)) {
                throw new \InvalidArgumentException("Literal page cannot be typed: $component");
            }
            $class = new \ReflectionClass($class)->getName();
            if (!isset($types[$class])) {
                throw new \InvalidArgumentException("Page DTO must be explicitly exported: $component");
            }
            $pages[$component] = ['type' => $types[$class], 'csrf' => $page['csrf']];
        }
        $routes = [];
        $declaredRoutes = self::index($snapshot->metadataFor('routing', 'routes'), 'name');
        foreach ($selection->routes as $name) {
            $routes[$name] = $declaredRoutes[$name] ?? throw new \InvalidArgumentException("Unknown route: $name");
        }
        ksort($types, SORT_STRING);
        ksort($pages, SORT_STRING);
        ksort($routes, SORT_STRING);

        return new self($types, $pages, $routes);
    }

    /**
     * @param class-string $class
     */
    private static function assertPageProperties(string $class): void
    {
        foreach (new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if (!$property->isStatic() && in_array($property->getName(), ['errors', 'csrf'], true)) {
                throw new \LogicException("Reserved page property: $class::$" . $property->getName());
            }
        }
    }

    /**
     * @param array<array-key, mixed> $metadata
     *
     * @return array<string, array<array-key, mixed>>
     */
    private static function index(array $metadata, string $key): array
    {
        $indexed = [];
        foreach ($metadata as $item) {
            if (
                !is_array($item)
                || !is_string($item[$key] ?? null)
                || isset($indexed[$item[$key]])
            ) {
                throw new \InvalidArgumentException("Invalid declaration metadata: $key");
            }
            $indexed[$item[$key]] = $item;
        }
        return $indexed;
    }
}
