<?php

declare(strict_types=1);

namespace Framework\Spikes\Fixture;

use DI\Container;
use Symfony\Component\HttpKernel\Controller\ControllerResolver;

final class DiControllerResolver extends ControllerResolver
{
    public function __construct(private readonly Container $container)
    {
        parent::__construct();
    }

    protected function instantiateController(string $class): object
    {
        $controller = $this->container->get($class);
        if (!is_object($controller)) {
            throw new \LogicException('Invalid controller');
        }
        return $controller;
    }
}
