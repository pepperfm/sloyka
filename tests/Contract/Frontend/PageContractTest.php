<?php

declare(strict_types=1);

namespace Sloyka\Tests\Contract\Frontend;

use Sloyka\Core\Arrayable;
use Sloyka\Frontend\Page;
use Sloyka\Tests\Fixtures\Frontend\ExampleProps;
use Sloyka\Frontend\Pages\PageRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageContractTest extends TestCase
{
    public function testSnapshotAndRegistryContract(): void
    {
        $title = 'before';
        $nested = ['title' => &$title];
        $props = ['nested' => &$nested];
        $page = page('Tasks/Show', $props);
        $title = 'after';
        $nested['extra'] = 1;
        $this->assertSame(['nested' => ['title' => 'before']], $page->props);

        $registry = new PageRegistry();
        $registry->add('Tasks/Show');
        $registry->add('Tasks/Index', ExampleProps::class);
        $registry->freeze();
        $registry->assertPage($page);
        $registry->assertPage(Page::render('Tasks/Index', new ExampleProps()));
        $this->assertSame([
            ['component' => 'Tasks/Show', 'propsClass' => null],
            ['component' => 'Tasks/Index', 'propsClass' => ExampleProps::class],
        ], $registry->metadata());
        $this->expectException(\LogicException::class);
        $registry->add('Late');
    }

    #[DataProvider('provideRejectsUnsupportedPropsCases')]
    public function testRejectsUnsupportedProps(mixed $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Page::render('Tasks/Show', ['value' => $value]);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideRejectsUnsupportedPropsCases(): iterable
    {
        yield 'nonfinite' => [INF];
        yield 'nan' => [NAN];
        yield 'unsafe integer' => [9007199254740992];
        yield 'invalid UTF8' => ["\xff"];
        yield 'sparse' => [[1 => 'x']];
        yield 'mixed map' => [[0 => 'x', 'a' => 1]];
        yield 'object' => [new \stdClass()];
        $recursive = [];
        $recursive['self'] = &$recursive;
        yield 'recursive' => [$recursive];
        yield 'depth' => [array_reduce(range(1, 34), static fn(mixed $v): array => [$v], 'deep')];
    }

    public function testReservedPropsCannotBeSupplied(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Page::render('Tasks/Show', ['errors' => []]);
    }

    public function testArrayableCanRepresentAListButPageRequiresAMap(): void
    {
        $list = new class implements Arrayable {
            /**
             * @return list<string>
             */
            public function toArray(): array
            {
                return ['first', 'second'];
            }
        };
        $this->assertSame(['first', 'second'], $list->toArray());

        $this->expectException(\InvalidArgumentException::class);
        Page::render('Tasks/Show', $list);
    }

    public function testDuplicatePageRejected(): void
    {
        $registry = new PageRegistry();
        $registry->add('Tasks/Show');
        $this->expectException(\InvalidArgumentException::class);
        $registry->add('Tasks/Show');
    }
}
