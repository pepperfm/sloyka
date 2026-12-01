<?php

declare(strict_types=1);

namespace Sloyka\Core\Composition;

/*
 * Снимок деклараций; инспекция не разрешает сервисы и не возвращает definitions.
 */
final readonly class Declarations
{
    /**
     * @internal
     *
     * @param list<array{id: string, dependencies: list<string>}> $modules
     * @param list<array{id: string, owner: string, overrides: ?string}> $bindings
     * @param list<array{owner: string, key: string, value: array<array-key, mixed>}> $metadata
     */
    public function __construct(
        public string $projectPath,
        public array $modules,
        public array $bindings,
        public array $metadata,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['modules' => $this->modules, 'bindings' => $this->bindings, 'metadata' => $this->metadata];
    }

    /**
     * @return array<array-key, mixed>
     */
    public function metadataFor(string $owner, string $key): array
    {
        foreach ($this->metadata as $item) {
            if ($item['owner'] === $owner && $item['key'] === $key) {
                return $item['value'];
            }
        }

        return [];
    }
}
