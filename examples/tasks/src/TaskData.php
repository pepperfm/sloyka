<?php

declare(strict_types=1);

namespace Example\Tasks;

/** Публичные scalar-данные задачи. */
final readonly class TaskData
{
    public function __construct(public int $id, public string $title, public bool $completed = false)
    {
    }

    /** @return array{id: int, title: string, completed: bool} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'title' => $this->title, 'completed' => $this->completed];
    }
}
