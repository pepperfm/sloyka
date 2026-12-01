<?php

declare(strict_types=1);

namespace Sloyka\Routing\Routes;

use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/*
 * Native matcher и generator используют одну декларативную модель.
 */
final class RouteCollectionFactory
{
    public static function create(RouteRegistry $registry): RouteCollection
    {
        $collection = new RouteCollection();
        foreach ($registry->routes as $definition) {
            $collection->add($definition->name, self::route($definition));
        }

        return $collection;
    }

    public static function route(RouteDefinition $definition): Route
    {
        return new Route(
            path: $definition->path,
            defaults: ['_controller' => $definition->handler],
            requirements: $definition->constraints,
            methods: [$definition->method],
        );
    }
}
