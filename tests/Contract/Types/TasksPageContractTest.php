<?php

declare(strict_types=1);

namespace Sloyka\Tests\Contract\Types;

use Example\Tasks\IndexProps;
use Example\Tasks\ShowProps;
use Example\Tasks\TaskData;
use Sloyka\Frontend\Page;
use Sloyka\Frontend\Pages\PageRegistry;
use PHPUnit\Framework\TestCase;

final class TasksPageContractTest extends TestCase
{
    public function testRealPageDeclarationsAndScalarSnapshots(): void
    {
        $registry = new PageRegistry();
        (require dirname(__DIR__, 3) . '/examples/tasks-current/pages.php')($registry);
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
        $this->assertSame(['tasks' => []], $empty->props);
        $this->assertSame(['tasks' => [$row]], $index->props);
        $this->assertSame(['task' => $row], $show->props);
        $this->assertSame(IndexProps::class, $index->propsClass);
        $this->assertSame(ShowProps::class, $show->propsClass);
    }

    public function testUnsafeIntegerCannotEnterTypedPageSnapshot(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsafe JavaScript integer.');
        Page::render('Tasks/Show', new ShowProps(new TaskData(9007199254740992, 'Task', '2026-01-01T00:00:00Z')));
    }
}
