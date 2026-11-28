<?php

declare(strict_types=1);

namespace Framework\Spikes\Fixture\Tests;

use DI\ContainerBuilder;
use DI\DependencyException;
use DI\NotFoundException;
use DI\Definition\Exception\InvalidDefinition;
use Framework\Spikes\Fixture\NativeContainer;
use Framework\Spikes\Shared\Di\CycleA;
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
use function DI\autowire;
use function DI\get;

final class RegistrationTest extends TestCase
{
    public function testMissingAlias(): void
    {
        $builder = new ContainerBuilder();
        $builder->addDefinitions([Greeting::class => get('missing.greeting')]);
        $container = $builder->build();
        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('missing.greeting');
        $container->get(Greeting::class);
    }

    public function testUnboundScalarFails(): void
    {
        $container = (new ContainerBuilder())->build();
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageMatches('/ScalarInput.*Parameter \$value.*no value defined or guessable/s');
        $container->get(ScalarInput::class);
    }

    public function testUnboundUnionFails(): void
    {
        $builder = new ContainerBuilder();
        $builder->addDefinitions([Greeting::class => get(DefaultGreeting::class), FixtureConfig::class => autowire()->constructor('fixture')]);
        $container = $builder->build();
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageMatches('/UnionInput.*Parameter \$value.*no value defined or guessable/s');
        $container->get(UnionInput::class);
    }

    public function testExplicitScalarAndUnion(): void
    {
        $builder = new ContainerBuilder();
        $builder->addDefinitions([
            ScalarInput::class => autowire()->constructor('explicit'),
            FixtureConfig::class => autowire()->constructor('fixture'),
            UnionInput::class => autowire()->constructor(get(FixtureConfig::class)),
        ]);
        $container = $builder->build();
        $scalar = $container->get(ScalarInput::class);
        $union = $container->get(UnionInput::class);
        self::assertInstanceOf(ScalarInput::class, $scalar);
        self::assertInstanceOf(UnionInput::class, $union);
        self::assertSame('explicit', $scalar->value);
        self::assertSame($container->get(FixtureConfig::class), $union->value);
    }

    #[RunInSeparateProcess]
    public function testCycleFails(): void
    {
        $container = (new ContainerBuilder())->build();
        $this->expectException(DependencyException::class);
        $this->expectExceptionMessageMatches('/Circular dependency.*CycleA.*CycleB/s');
        $container->get(CycleA::class);
    }

    public function testNativeOverrideAndLazyResolution(): void
    {
        $builder = new ContainerBuilder();
        $builder->addDefinitions(['fixture.value' => 'first']);
        $builder->addDefinitions(['fixture.value' => 'second']);
        $container = $builder->build();
        self::assertSame('second', $container->get('fixture.value'));
        // Нативный debug содержит значения; не использовать его как публичную диагностику.
        self::assertStringContainsString('second', $container->debugEntry('fixture.value'));
        // Сам контейнер изменяем: freeze относится к декларациям, а не к native API.
        $container->set('fixture.value', 'runtime');
        self::assertSame('runtime', $container->get('fixture.value'));
    }

    public function testBuilderFreeze(): void
    {
        $builder = new ContainerBuilder();
        $builder->addDefinitions(['fixture.value' => 'first']);
        $container = $builder->build();
        self::assertContains('fixture.value', $container->getKnownEntryNames());
        $this->expectException(\LogicException::class);
        $builder->addDefinitions(['fixture.value' => 'late']);
    }

    public function testNativeReuseDoesNotResetCapturedService(): void
    {
        $container = NativeContainer::build('A');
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
