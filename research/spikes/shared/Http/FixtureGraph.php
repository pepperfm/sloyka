<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Http;

use DI\Container;
use DI\ContainerBuilder;
use Framework\Spikes\Shared\Di\DefaultGreeting;
use Framework\Spikes\Shared\Di\FixtureConfig;
use Framework\Spikes\Shared\Di\Greeting;
use Framework\Spikes\Shared\Di\OperationIdentity;
use function DI\autowire;
use function DI\get;

final class FixtureGraph
{
    public static function build(string $identity, Effects $effects): Container
    {
        $builder = new ContainerBuilder();
        $builder->addDefinitions([
            Greeting::class => get(DefaultGreeting::class),
            FixtureConfig::class => autowire()->constructor('container'),
            OperationIdentity::class => autowire()->constructor($identity),
            Effects::class => $effects,
        ]);
        return $builder->build();
    }
}
