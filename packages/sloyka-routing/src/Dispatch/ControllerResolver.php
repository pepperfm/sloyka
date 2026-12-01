<?php

declare(strict_types=1);

namespace Sloyka\Routing\Dispatch;

use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ControllerResolver as NativeControllerResolver;

/*
 * Нативное разрешение callable с DI вместо самостоятельного new.
 */
final class ControllerResolver extends NativeControllerResolver
{
    public function __construct(private readonly ContainerInterface $container)
    {
        parent::__construct();
    }

    public function getController(Request $request): callable|false
    {
        $handler = $request->attributes->get('_controller');
        if (
            is_array($handler)
            && is_string($handler[0] ?? null)
            && is_string($handler[1] ?? null)
        ) {
            if (!new \ReflectionMethod($handler[0], $handler[1])->isPublic()) {
                throw new \LogicException('Controller method is not public.');
            }
        }

        return parent::getController($request);
    }

    protected function instantiateController(string $class): object
    {
        $controller = $this->container->get($class);
        if (!is_object($controller) || !$controller instanceof $class) {
            throw new \LogicException('Invalid controller definition.');
        }

        return $controller;
    }
}
