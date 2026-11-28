<?php

declare(strict_types=1);

namespace Framework\Spikes\Fixture;

use Framework\Spikes\Shared\Di\Consumer;
use Framework\Spikes\Shared\Di\DefaultGreeting;
use Framework\Spikes\Shared\Di\FixtureConfig;
use Framework\Spikes\Shared\Di\FixtureFactory;
use Framework\Spikes\Shared\Di\Greeting;
use Framework\Spikes\Shared\Di\IdentityCapturingService;
use Framework\Spikes\Shared\Di\OperationIdentity;
use Framework\Spikes\Shared\Di\ResourceProbe;
use Framework\Spikes\Shared\Di\SharedService;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

final class NativeContainer
{
    public static function build(string $identity): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        foreach ([
            DefaultGreeting::class,
            Consumer::class,
            FixtureFactory::class,
            SharedService::class,
            ResourceProbe::class,
            IdentityCapturingService::class,
        ] as $class) {
            $builder->register($class)->setAutowired(true)->setPublic(true);
        }
        $builder->setAlias(Greeting::class, DefaultGreeting::class)->setPublic(true);
        $builder->register(FixtureConfig::class)->setArguments(['fixture'])->setPublic(true);
        $builder->register(OperationIdentity::class)->setArguments([$identity])->setPublic(true);
        $builder->register('factory.consumer', Consumer::class)
            ->setFactory([new Reference(FixtureFactory::class), 'create'])
            ->setPublic(true);
        $builder->compile();

        return $builder;
    }
}
