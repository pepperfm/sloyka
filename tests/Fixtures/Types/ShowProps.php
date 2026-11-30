<?php

declare(strict_types=1);

namespace Framework\Tests\Fixtures\Types;

use Example\Tasks\TaskData;
use Framework\Frontend\PageProps;

final readonly class ShowProps implements PageProps
{
    public function __construct(public TaskData $task, private string $internal = 'fixture-private')
    {
    }

    /** @return array{task: array{id: int, title: string, created_at: string, completed: bool}} */
    public function toArray(): array
    {
        if ($this->internal === '') {
            throw new \LogicException('Expected private fixture.');
        }

        return ['task' => $this->task->toArray()];
    }
}
