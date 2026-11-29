<?php

declare(strict_types=1);

namespace Framework\Tests\Integration\Core;

use DI\Definition\Exception\InvalidDefinition;
use Framework\Core\Application;
use Framework\Core\Registration;
use Framework\Tests\Fixtures\Core\TestModule;
use PHPUnit\Framework\TestCase;

use function DI\add;
use function DI\autowire;
use function DI\decorate;
use function DI\factory;
use function DI\get;
use function DI\value;

interface Clock
{
}

final class RealClock implements Clock
{
}

final readonly class Config
{
    public function __construct(public string $name)
    {
    }
}

final readonly class Entrypoint
{
    public function __construct(public Clock $clock, public Config $config)
    {
    }
}

final readonly class MissingService
{
    public function __construct(public string $missing)
    {
    }
}

final readonly class AmbiguousService
{
    public function __construct(public RealClock|Config $dependency)
    {
    }
}

final class ApplicationTest extends TestCase
{
    public function testNativeDefinitionsAndIsolatedLazyGraphs(): void
    {
        $constructed = 0;
        $module = new TestModule('core', [], static function (Registration $r) use (&$constructed): void {
            $r->define(Clock::class, get(RealClock::class));
            $r->define(RealClock::class, factory(static function () use (&$constructed): RealClock {
                $constructed++;
                return new RealClock();
            }));
            $r->define(Config::class, value(new Config('configured')));
            $r->define(Entrypoint::class, autowire());
            $r->metadata('example', ['name' => 'entrypoint']);
        });
        $builder = Application::configure(__DIR__)->with($module);
        $snapshot = $builder->declare();
        $this->assertNotConstructed($constructed);
        $first = $builder->build();
        $this->assertNotConstructed($constructed);
        self::assertSame($snapshot, $builder->declare());
        self::assertSame($first, $builder->build());
        $entry = $first->get(Entrypoint::class);
        self::assertSame('configured', $entry->config->name);
        self::assertSame($entry, $first->get(Entrypoint::class));
        self::assertSame($entry->clock, $first->get(Clock::class));
        self::assertSame(1, $constructed);
        $second = Application::configure(__DIR__)->with($module)->build()->get(Entrypoint::class);
        self::assertNotSame($entry, $second);
        self::assertNotSame($entry->clock, $second->clock);
        self::assertNotSame($entry->config, $second->config);
        self::assertSame(2, $constructed);
    }

    public function testMissingDependencyIsLazyDeveloperError(): void
    {
        $app = Application::configure(__DIR__)->build();
        $this->expectException(InvalidDefinition::class);
        $app->get(MissingService::class);
    }

    public function testAmbiguousDependencyIsLazyDeveloperError(): void
    {
        $app = Application::configure(__DIR__)->build();
        $this->expectException(InvalidDefinition::class);
        $app->get(AmbiguousService::class);
    }

    public function testNativeDecorationKeepsPriorDefinitionSources(): void
    {
        $base = new TestModule('base', [], static function (Registration $r): void {
            $r->define('key', 'original');
        });
        $other = new TestModule('other', ['base'], static function (Registration $r): void {
            $r->override('key', 'base', decorate(static fn (string $old): string => $old . '-module'));
        });
        $builder = Application::configure(__DIR__)->with($other, $base)
            ->override('key', 'other', decorate(static fn (string $old): string => $old . '-user'))
            ->override('key', '@user', decorate(static fn (string $old): string => $old . '-again'));
        self::assertSame('original-module-user-again', $builder->build()->get('key'));
    }

    public function testNativeArrayExtensionKeepsPriorDefinition(): void
    {
        $base = new TestModule('base', [], static function (Registration $r): void {
            $r->define('items', ['first']);
        });
        $builder = Application::configure(__DIR__)->with($base)
            ->override('items', 'base', add(['second']));
        self::assertSame(['first', 'second'], $builder->build()->get('items'));
    }

    private function assertNotConstructed(int $constructed): void
    {
        self::assertSame(0, $constructed);
    }
}
