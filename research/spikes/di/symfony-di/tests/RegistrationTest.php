<?php

declare(strict_types=1);

namespace Framework\Spikes\Fixture\Tests;

use Framework\Spikes\Shared\Di\CycleA;
use Framework\Spikes\Shared\Di\CycleB;
use Framework\Spikes\Shared\Di\DefaultGreeting;
use Framework\Spikes\Shared\Di\IdentityCapturingService;
use Framework\Spikes\Shared\Di\OperationIdentity;
use Framework\Spikes\Shared\Di\SharedService;
use Framework\Spikes\Shared\Di\FixtureConfig;
use Framework\Spikes\Shared\Di\Greeting;
use Framework\Spikes\Shared\Di\ScalarInput;
use Framework\Spikes\Shared\Di\UnionInput;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\RuntimeException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\DependencyInjection\Reference;

final class RegistrationTest extends TestCase
{
    public function testMissingAlias(): void
    {
        $builder = new ContainerBuilder();
        $builder->setAlias(Greeting::class, 'missing.greeting')->setPublic(true);
        $this->expectException(ServiceNotFoundException::class);
        $this->expectExceptionMessage('missing.greeting');
        $builder->compile();
    }

    public function testUnboundScalarFails(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(ScalarInput::class)->setAutowired(true)->setPublic(true);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/Cannot autowire.*ScalarInput.*\$value.*string/s');
        $builder->compile();
    }

    public function testUnboundUnionFails(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(DefaultGreeting::class);
        $builder->setAlias(Greeting::class, DefaultGreeting::class);
        $builder->register(FixtureConfig::class)->setArguments(['fixture']);
        $builder->register(UnionInput::class)->setAutowired(true)->setPublic(true);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/Cannot autowire.*UnionInput.*\$value.*FixtureConfig.*Greeting/s');
        $builder->compile();
    }

    public function testExplicitScalarAndUnion(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(ScalarInput::class)->setArguments(['explicit'])->setPublic(true);
        $builder->register(FixtureConfig::class)->setArguments(['fixture'])->setPublic(true);
        $builder->register(UnionInput::class)
            ->setArguments([new Reference(FixtureConfig::class)])
            ->setPublic(true);
        $builder->compile();
        $scalar = $builder->get(ScalarInput::class);
        $union = $builder->get(UnionInput::class);
        self::assertInstanceOf(ScalarInput::class, $scalar);
        self::assertInstanceOf(UnionInput::class, $union);
        self::assertSame('explicit', $scalar->value);
        self::assertSame($builder->get(FixtureConfig::class), $union->value);
    }

    #[RunInSeparateProcess]
    public function testCycleFails(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(CycleA::class)->setAutowired(true)->setPublic(true);
        $builder->register(CycleB::class)->setAutowired(true)->setPublic(true);
        $this->expectException(ServiceCircularReferenceException::class);
        $this->expectExceptionMessageMatches('/Circular reference.*CycleA.*CycleB/s');
        $builder->compile();
    }

    public function testNativeOverrideAndLazyResolution(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(FixtureConfig::class)->setArguments(['first'])->setPublic(true);
        $builder->register(FixtureConfig::class)->setArguments(['second'])->setPublic(true);
        // Инспекция definition содержит аргументы; не выводить их в публичной диагностике.
        self::assertSame(['second'], $builder->getDefinition(FixtureConfig::class)->getArguments());
        $builder->compile();
        $config = $builder->get(FixtureConfig::class);
        self::assertInstanceOf(FixtureConfig::class, $config);
        self::assertSame('second', $config->prefix);
        self::assertSame($config, $builder->get(FixtureConfig::class));
    }

    public function testBuilderFreeze(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(FixtureConfig::class)->setArguments(['fixture'])->setPublic(true);
        self::assertTrue($builder->hasDefinition(FixtureConfig::class));
        $builder->compile();
        self::assertSame(FixtureConfig::class, $builder->getDefinition(FixtureConfig::class)->getClass());
        $this->expectException(\Symfony\Component\DependencyInjection\Exception\BadMethodCallException::class);
        $builder->register('late', FixtureConfig::class);
    }

    public function testNativeReuseDoesNotResetCapturedService(): void
    {
        $container = new ContainerBuilder();
        $container->register(OperationIdentity::class)->setSynthetic(true)->setPublic(true);
        $container->register(SharedService::class)->setPublic(true);
        $container->register(IdentityCapturingService::class)->setAutowired(true)->setPublic(true);
        $container->compile();
        $container->set(OperationIdentity::class, new OperationIdentity('A'));
        $shared = $container->get(SharedService::class);
        $captured = $container->get(IdentityCapturingService::class);
        self::assertInstanceOf(SharedService::class, $shared);
        self::assertInstanceOf(IdentityCapturingService::class, $captured);
        $container->set(OperationIdentity::class, new OperationIdentity('B'));
        $identity = $container->get(OperationIdentity::class);
        self::assertInstanceOf(OperationIdentity::class, $identity);
        self::assertSame($shared, $container->get(SharedService::class));
        self::assertSame('B', $shared->describe($identity));
        self::assertSame('A', $captured->identity->value);
        self::assertSame($captured, $container->get(IdentityCapturingService::class));
    }
}
