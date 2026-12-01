<?php

declare(strict_types=1);

namespace Sloyka\Tests\Unit\Core;

use PHPUnit\Framework\TestCase;
use Sloyka\Core\Traits\Conditionable;
use Sloyka\Core\Traits\Dumpable;
use Sloyka\Core\Traits\Makeable;
use Symfony\Component\VarDumper\VarDumper;

final class TraitsTest extends TestCase
{
    public function testMakeForwardsNamedAndPositionalArguments(): void
    {
        $subject = TraitChild::make(count: 2, name: 'test');

        $this->assertInstanceOf(TraitChild::class, $subject);
        $this->assertSame('test', $subject->name);
        $this->assertSame(2, $subject->count);
        $this->assertSame(3, TraitSubject::make('other', 3)->count);
        $this->assertSame('final', FinalTraitSubject::make(name: 'final')->name);
    }

    public function testConditionsKeepOriginalObjectAndPassValue(): void
    {
        $subject = TraitSubject::make('test');
        $result = $subject
            ->when(3, static function (TraitSubject $item, int $value): string {
                $item->count += $value;

                return 'ignored';
            })
            ->unless(false, static function (TraitSubject $item): void {
                $item->count++;
            })
            ->when(false, static function (): never {
                throw new \LogicException('Unexpected callback');
            }, static function (TraitSubject $item): void {
                $item->count++;
            })
            ->unless(true, static function (): never {
                throw new \LogicException('Unexpected callback');
            }, static function (TraitSubject $item): void {
                $item->count++;
            });

        $this->assertSame($subject, $result);
        $this->assertSame(6, $subject->count);
        $this->assertSame($subject, $subject->when('0', static function (): never {
            throw new \LogicException('Unexpected callback');
        }));
        $this->assertSame($subject, $subject->unless(true, static function (): never {
            throw new \LogicException('Unexpected callback');
        }));
    }

    public function testDumpPreservesChainAndExtraArguments(): void
    {
        $subject = TraitSubject::make('test');
        $values = [];
        $previous = VarDumper::setHandler(static function (mixed $value) use (&$values): void {
            $values[] = $value;
        });
        try {
            $this->assertSame($subject, $subject->dump('extra', 42));
            $this->assertSame([$subject, 'extra', 42], $values);
        } finally {
            VarDumper::setHandler($previous);
        }
    }

    public function testDumpHonorsExplicitDebugInfoForReceiver(): void
    {
        $subject = new class {
            use Dumpable;

            private string $secret = 'secret-token';

            /**
             * @return array{visible: string}
             */
            public function __debugInfo(): array
            {
                return ['visible' => $this->secret !== '' ? 'safe' : 'empty'];
            }
        };
        $values = [];
        $previous = VarDumper::setHandler(static function (mixed $value) use (&$values): void {
            $values[] = $value;
        });
        try {
            $this->assertSame($subject, $subject->dump());
            $this->assertSame([['visible' => 'safe']], $values);
        } finally {
            VarDumper::setHandler($previous);
        }
    }
}

class TraitSubject
{
    use Conditionable;
    use Dumpable;
    use Makeable;

    public function __construct(public string $name, public int $count = 0)
    {
    }
}

final class TraitChild extends TraitSubject
{
}

final readonly class FinalTraitSubject
{
    use Makeable;

    public function __construct(public string $name)
    {
    }
}
