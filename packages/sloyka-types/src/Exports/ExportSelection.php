<?php

declare(strict_types=1);

namespace Sloyka\Types\Exports;

/*
 * Явный opt-in: экспорт DTO, named routes и typed pages.
 */
final readonly class ExportSelection
{
    /**
     * @var list<array{class: string, name: string}>
     */
    public array $types;

    /**
     * @var list<string>
     */
    public array $routes;

    /**
     * @var list<array{component: string, csrf: bool}>
     */
    public array $pages;

    /**
     * @param array<array-key, mixed> $types
     * @param array<array-key, mixed> $routes
     * @param array<array-key, mixed> $pages
     */
    public function __construct(array $types, array $routes, array $pages = [])
    {
        if (
            !array_is_list($types)
            || !array_is_list($routes)
            || !array_is_list($pages)
        ) {
            throw new \InvalidArgumentException('Export selection must contain lists.');
        }

        $validatedTypes = [];
        $classes = [];
        $names = [];
        foreach ($types as $index => $type) {
            if (
                !is_array($type)
                || count($type) !== 2
                || !is_string($type['class'] ?? null)
                || trim($type['class']) === ''
                || trim($type['class']) !== $type['class']
                || !is_string($type['name'] ?? null)
            ) {
                throw new \InvalidArgumentException("Invalid type export at index $index");
            }
            $name = $type['name'];
            $class = $type['class'];
            if (
                preg_match('/^[A-Z][A-Za-z0-9_]*$/D', $name) !== 1
                || in_array($name, ['Array', 'ReadonlyArray', 'Record', 'Partial', 'PageMap', 'ProtocolProps'], true)
                || isset($classes[$class])
                || isset($names[$name])
            ) {
                throw new \InvalidArgumentException("Invalid or duplicate type export: $name");
            }
            $classes[$class] = true;
            $names[$name] = true;
            $validatedTypes[] = ['class' => $class, 'name' => $name];
        }

        $validatedRoutes = [];
        foreach ($routes as $index => $route) {
            if (
                !is_string($route)
                || trim($route) === ''
                || trim($route) !== $route
            ) {
                throw new \InvalidArgumentException("Invalid route export at index $index");
            }
            $validatedRoutes[] = $route;
        }
        if (count($validatedRoutes) !== count(array_unique($validatedRoutes))) {
            throw new \InvalidArgumentException('Duplicate route export.');
        }

        $validatedPages = [];
        foreach ($pages as $index => $page) {
            if (
                !is_array($page)
                || count($page) !== 2
                || !is_string($page['component'] ?? null)
                || trim($page['component']) === ''
                || trim($page['component']) !== $page['component']
                || !is_bool($page['csrf'] ?? null)
            ) {
                throw new \InvalidArgumentException("Invalid page export at index $index");
            }
            $validatedPages[] = ['component' => $page['component'], 'csrf' => $page['csrf']];
        }
        $components = array_column($validatedPages, 'component');
        if (count($components) !== count(array_unique($components))) {
            throw new \InvalidArgumentException('Duplicate page export.');
        }

        $this->types = $validatedTypes;
        $this->routes = $validatedRoutes;
        $this->pages = $validatedPages;
    }
}
