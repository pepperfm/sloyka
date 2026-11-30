<?php

declare(strict_types=1);

use Example\Tasks\TaskData;
use Framework\Frontend\PageProps;

enum WireState: string
{
    case Open = 'open';
}

/** Ограниченная проба явного wire-экспорта, не контракт приложения. */
final readonly class WireProbe implements PageProps
{
    /** @param list<TaskData> $tasks */
    public function __construct(
        public array $tasks,
        public ?string $nullable,
        private string $privateValue,
        private bool $includeOptional = false,
    ) {
    }

    public function hasPrivateValue(): bool
    {
        return $this->privateValue !== '';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'tasks' => array_map(static fn (TaskData $task): array => $task->toArray(), $this->tasks),
            'nullable' => $this->nullable,
            'emptyList' => [],
            'map' => ['a' => true],
            'state' => WireState::Open->value,
            'safeMin' => -9007199254740991,
            'safeMax' => 9007199254740991,
            'ratio' => 1.25,
            'decimal' => '12345678901234567890.01',
            'date' => '2026-11-30T00:00:00+00:00',
        ] + ($this->includeOptional ? ['optional' => null] : []);
    }
}
