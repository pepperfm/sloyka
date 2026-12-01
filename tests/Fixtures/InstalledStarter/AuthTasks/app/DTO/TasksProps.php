<?php

declare(strict_types=1);

namespace App\DTO;

use Sloyka\Core\Arrayable;

final readonly class TasksProps implements Arrayable
{
    /**
     * @param list<TaskData> $tasks
     */
    public function __construct(
        public string $user,
        public array $tasks,
        public string $taskToken,
        public string $logoutToken,
    ) {
    }

    /**
     * @return array{user: string, tasks: list<array{id: int, title: string, completed: bool}>, taskToken: string, logoutToken: string}
     */
    public function toArray(): array
    {
        return [
            'user' => $this->user,
            'tasks' => array_map(static fn(TaskData $task): array => $task->toArray(), $this->tasks),
            'taskToken' => $this->taskToken,
            'logoutToken' => $this->logoutToken,
        ];
    }
}
