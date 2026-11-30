<?php

declare(strict_types=1);

namespace Framework\Tests\Contract\Types;

use Example\Tasks\IndexProps;
use Example\Tasks\ShowProps;
use Example\Tasks\TaskData;
use Framework\Frontend\Page;
use Framework\Frontend\PageRegistry;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class TasksPageContractTest extends TestCase
{
    public function testRealPageDeclarationsAndScalarSnapshots(): void
    {
        $registry = new PageRegistry();
        (require dirname(__DIR__, 3) . '/examples/tasks/pages.php')($registry);
        $registry->add('Literal');
        $registry->freeze();
        $row = ['id' => 9007199254740991, 'title' => 'Задача', 'created_at' => '2026-01-01T00:00:00Z', 'completed' => false];
        $task = new TaskData($row['id'], $row['title'], $row['created_at']);
        $empty = Page::render('Tasks/Index', new IndexProps([]));
        $index = Page::render('Tasks/Index', new IndexProps([$task]));
        $show = Page::render('Tasks/Show', new ShowProps($task));
        foreach ([$empty, $index, $show, Page::render('Literal', ['value' => true])] as $page) {
            $registry->assertPage($page);
        }
        self::assertSame(['tasks' => []], $empty->props);
        self::assertSame(['tasks' => [$row]], $index->props);
        self::assertSame(['task' => $row], $show->props);
        self::assertSame(IndexProps::class, $index->propsClass);
        self::assertSame(ShowProps::class, $show->propsClass);
    }

    public function testUnsafeIntegerCannotEnterTypedPageSnapshot(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsafe JavaScript integer.');
        Page::render('Tasks/Show', new ShowProps(new TaskData(9007199254740992, 'Task', '2026-01-01T00:00:00Z')));
    }
}
