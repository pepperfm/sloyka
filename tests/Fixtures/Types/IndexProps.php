<?php

declare(strict_types=1);

namespace Framework\Tests\Fixtures\Types;

use Example\Tasks\TaskData;
use Framework\Frontend\PageProps;

/** Typed fixture; production Tasks пока использует literal maps. */
final readonly class IndexProps implements PageProps
{
    /** @param list<TaskData> $tasks */
    public function __construct(public array $tasks)
    {
    }

    /** @return array{tasks: list<array{id: int, title: string, completed: bool}>} */
    public function toArray(): array
    {
        return ['tasks' => array_map(static fn (TaskData $task): array => $task->toArray(), $this->tasks)];
    }
}
