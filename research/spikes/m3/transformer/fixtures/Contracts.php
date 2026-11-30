<?php

declare(strict_types=1);

namespace M3\Probe;

use Spatie\TypeScriptTransformer\Attributes\Optional;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

final readonly class Task
{
    public function __construct(public int $id, public string $title, public bool $completed, public string $url)
    {
    }
}

final readonly class IndexProps
{
    /**
     * @param list<Task> $tasks
     * @param array{title?: string} $errors
     */
    public function __construct(public array $tasks, public string $action, public string $csrf, public array $errors)
    {
    }
}

#[TypeScript(name: 'CreateTaskWire')]
final readonly class Input
{
    public function __construct(public string $title)
    {
    }
}

enum State: string
{
    case Open = 'open';
    case Done = 'done';
}

final readonly class Additional
{
    public function __construct(public ?string $nullable, #[Optional] public ?string $optional, public State $state)
    {
    }
}

final readonly class Unsupported
{
    public function __construct(public mixed $value)
    {
    }
}

final readonly class MissingReference
{
    public function __construct(public \DateTimeImmutable $date)
    {
    }
}

#[TypeScript(name: 'Task')]
final readonly class Collision
{
    public function __construct(public int $different)
    {
    }
}

final readonly class RawOverride
{
    public function __construct(
        #[\Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType('any')]
        public string $value,
    ) {
    }
}

final readonly class TypeOverride
{
    public function __construct(
        #[\Spatie\TypeScriptTransformer\Attributes\TypeScriptType('int')]
        public string $value,
    ) {
    }
}
