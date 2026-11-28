<?php

declare(strict_types=1);

namespace Framework\Spikes\Fixture;

use DI\Container;
use DI\ContainerBuilder;
use Framework\Spikes\Shared\Di\Consumer;
use Framework\Spikes\Shared\Di\DefaultGreeting;
use Framework\Spikes\Shared\Di\FixtureConfig;
use Framework\Spikes\Shared\Di\FixtureFactory;
use Framework\Spikes\Shared\Di\Greeting;
use Framework\Spikes\Shared\Di\OperationIdentity;
use function DI\autowire;
use function DI\factory;
use function DI\get;

final class NativeContainer
{
    public static function build(string $identity): Container
    {
        $builder = new ContainerBuilder();
        $builder->addDefinitions([
            Greeting::class => get(DefaultGreeting::class),
            FixtureConfig::class => autowire()->constructor('fixture'),
            OperationIdentity::class => autowire()->constructor($identity),
            'factory.consumer' => factory(
                static fn (FixtureFactory $factory): Consumer => $factory->create(),
            ),
        ]);

        return $builder->build();
    }
}
