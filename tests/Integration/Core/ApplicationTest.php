<?php

declare(strict_types=1);

namespace Sloyka\Tests\Integration\Core;

use DI\Definition\Exception\InvalidDefinition;
use DI\DependencyException;
use DI\NotFoundException;
use Sloyka\Core\Application;
use Sloyka\Core\Composition\Registration;
use Sloyka\Tests\Fixtures\Core\TestModule;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

use function DI\add;
use function DI\autowire;
use function DI\decorate;
use function DI\factory;
use function DI\get;
use function DI\value;

interface ClockContract
{
}

final class RealClock implements ClockContract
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
    public function __construct(public ClockContract $clock, public Config $config)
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
    public function __construct(public Config|RealClock $dependency)
    {
    }
}

final readonly class CycleA
{
    public function __construct(public CycleB $dependency)
    {
    }
}

final readonly class CycleB
{
    public function __construct(public CycleA $dependency)
    {
    }
}

final class ApplicationTest extends TestCase
{
    public function testNativeDefinitionsAndIsolatedLazyGraphs(): void
    {
        $constructed = 0;
        $module = new TestModule('core', [], static function (Registration $r) use (&$constructed): void {
            $r->define(ClockContract::class, get(RealClock::class));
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
        $this->assertSame($snapshot, $builder->declare());
        $this->assertSame($first, $builder->build());
        $entry = $first->get(Entrypoint::class);
        $this->assertSame('configured', $entry->config->name);
        $this->assertSame($entry, $first->get(Entrypoint::class));
        $this->assertSame($entry->clock, $first->get(ClockContract::class));
        $this->assertSame(1, $constructed);
        $second = Application::configure(__DIR__)->with($module)->build()->get(Entrypoint::class);
        $this->assertNotSame($entry, $second);
        $this->assertNotSame($entry->clock, $second->clock);
        $this->assertNotSame($entry->config, $second->config);
        $this->assertSame(2, $constructed);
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
            $r->override('key', 'base', decorate(static fn(string $old): string => $old . '-module'));
        });
        $builder = Application::configure(__DIR__)->with($other, $base)
            ->override('key', 'other', decorate(static fn(string $old): string => $old . '-user'))
            ->override('key', '@user', decorate(static fn(string $old): string => $old . '-again'));
        $this->assertSame('original-module-user-again', $builder->build()->get('key'));
    }

    public function testNativeArrayExtensionKeepsPriorDefinition(): void
    {
        $base = new TestModule('base', [], static function (Registration $r): void {
            $r->define('items', ['first']);
        });
        $builder = Application::configure(__DIR__)->with($base)
            ->override('items', 'base', add(['second']));
        $this->assertSame(['first', 'second'], $builder->build()->get('items'));
    }

    public function testMissingAliasIsLazyDeveloperError(): void
    {
        $app = Application::configure(__DIR__)->with(new TestModule('alias', [], static function (Registration $r): void {
            $r->define(ClockContract::class, get('missing.clock'));
        }))->build();

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('missing.clock');
        $app->get(ClockContract::class);
    }

    public function testExplicitConstructorScalarAndUnionDefinitions(): void
    {
        $app = Application::configure(__DIR__)->with(new TestModule('definitions', [], static function (Registration $r): void {
            $r->define(MissingService::class, autowire()->constructor('explicit'));
            $r->define(Config::class, autowire()->constructor('configured'));
            $r->define(AmbiguousService::class, autowire()->constructor(get(Config::class)));
        }))->build();

        $this->assertSame('explicit', $app->get(MissingService::class)->missing);
        $this->assertSame($app->get(Config::class), $app->get(AmbiguousService::class)->dependency);
    }

    #[RunInSeparateProcess]
    public function testCircularNativeDependencyFails(): void
    {
        $app = Application::configure(__DIR__)->build();
        $this->expectException(DependencyException::class);
        $this->expectExceptionMessageMatches('/Circular dependency.*CycleA.*CycleB/s');
        $app->get(CycleA::class);
    }

    private function assertNotConstructed(int $constructed): void
    {
        $this->assertSame(0, $constructed);
    }
}
