<?php

declare(strict_types=1);

namespace Sloyka\Core;

use Sloyka\Core\Composition\Declarations;
use Sloyka\Core\Composition\ModuleContract;
use Sloyka\Core\Composition\ModuleRegistry;
use Sloyka\Core\Composition\Registration;
use DI\ContainerBuilder;

/*
 * Владеет декларативной сборкой одного графа приложения.
 */
final class ApplicationBuilder
{
    public const string USER_OWNER = '@user';

    /*
     * PHP-DI самостоятельно регистрирует эти четыре идентификатора.
     */
    private const array RESERVED_BINDINGS = [
        'DI\Container',
        'Psr\Container\ContainerInterface',
        'DI\FactoryInterface',
        'Invoker\InvokerInterface',
    ];

    /**
     * @var list<ModuleContract>
     */
    private array $modules = [];

    /**
     * @var list<array{id: string, owner: string, definition: mixed}>
     */
    private array $overrides = [];

    /**
     * @var list<array<string, mixed>>
     */
    private array $definitionSources = [];

    private bool $frozen = false;

    private ?Declarations $declarations = null;

    private ?Application $application = null;

    public function __construct(private readonly string $projectPath)
    {
        if (trim($projectPath) === '') {
            throw new \InvalidArgumentException('Project path is empty.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['frozen' => $this->frozen, 'declarations' => $this->declarations];
    }

    private function __clone()
    {
    }

    public function with(ModuleContract ...$modules): self
    {
        $this->ensureOpen();
        foreach ($modules as $module) {
            $this->modules[] = $module;
        }

        return $this;
    }

    public function override(string $id, string $expectedOwner, mixed $definition): self
    {
        $this->ensureOpen();
        $this->overrides[] = ['id' => $id, 'owner' => $expectedOwner, 'definition' => $definition];

        return $this;
    }

    public function declare(): Declarations
    {
        if ($this->declarations !== null) {
            return $this->declarations;
        }
        $this->ensureOpen();
        $this->frozen = true;

        $ordered = new ModuleRegistry()->order($this->modules);
        $modules = [];
        $sources = [];
        $bindings = [];
        $sealed = [];
        $metadata = [];

        foreach ($ordered as $entry) {
            $owner = $entry['id'];
            $dependencies = $entry['dependencies'];
            $modules[] = ['id' => $owner, 'dependencies' => $dependencies];
            $definitions = [];
            $registration = new Registration(
                static function (string $id, mixed $definition, ?string $expectedOwner, bool $overridable) use (
                    &$definitions,
                    &$bindings,
                    &$sealed,
                    $owner,
                    $dependencies,
                ): void {
                    self::recordBinding($definitions, $bindings, $sealed, $owner, $dependencies, $id, $definition, $expectedOwner, $overridable);
                },
                static function (string $key, array $value) use (&$metadata, $owner): void {
                    self::recordMetadata($metadata, $owner, $key, $value);
                },
            );
            try {
                $entry['module']->register($registration);
            } finally {
                $registration->close();
            }
            if ($definitions !== []) {
                $sources[] = $definitions;
            }
        }

        foreach ($this->overrides as $override) {
            $definitions = [];
            self::recordBinding($definitions, $bindings, $sealed, self::USER_OWNER, [], $override['id'], $override['definition'], $override['owner'], true);
            $sources[] = $definitions;
        }

        $this->modules = [];
        $this->overrides = [];
        $this->definitionSources = $sources;

        return $this->declarations = new Declarations(
            $this->projectPath,
            $modules,
            array_values($bindings),
            $metadata,
        );
    }

    public function build(): Application
    {
        if ($this->application !== null) {
            return $this->application;
        }
        $snapshot = $this->declare();
        $builder = new ContainerBuilder();
        $builder->addDefinitions(...$this->definitionSources);
        $application = new Application($builder->build(), $snapshot);
        $this->definitionSources = [];

        return $this->application = $application;
    }

    /**
     * @param array<string, mixed> $definitions
     * @param array<string, array{id: string, owner: string, overrides: ?string}> $bindings
     * @param array<string, true> $sealed
     * @param list<string> $dependencies
     */
    private static function recordBinding(
        array &$definitions,
        array &$bindings,
        array &$sealed,
        string $owner,
        array $dependencies,
        string $id,
        mixed $definition,
        ?string $expectedOwner,
        bool $overridable,
    ): void {
        if (
            trim($id) === ''
            || (string) (int) $id === $id
            || str_contains($id, '*')
            || in_array($id, self::RESERVED_BINDINGS, true)
        ) {
            throw new \InvalidArgumentException("Invalid binding id: $id");
        }

        $current = $bindings[$id]['owner'] ?? null;
        if ($expectedOwner === null && $current !== null) {
            throw new \LogicException("Duplicate binding: $id ($current, $owner)");
        }
        if ($expectedOwner !== null && (
            $current !== $expectedOwner
            || ($owner !== self::USER_OWNER && !in_array($expectedOwner, $dependencies, true))
        )) {
            throw new \LogicException("Invalid override: $id by $owner expected $expectedOwner");
        }

        if (isset($sealed[$id])) {
            throw new \LogicException("Binding is not overridable: $id");
        }
        if (!$overridable) {
            $sealed[$id] = true;
        }

        $definitions[$id] = $definition;
        $bindings[$id] = ['id' => $id, 'owner' => $owner, 'overrides' => $current];
    }

    /**
     * @param list<array{owner: string, key: string, value: array<array-key, mixed>}> $metadata
     * @param array<array-key, mixed> $value
     */
    private static function recordMetadata(array &$metadata, string $owner, string $key, array $value): void
    {
        if (trim($key) === '') {
            throw new \InvalidArgumentException("Empty metadata key for $owner");
        }
        foreach ($metadata as $item) {
            if ($item['owner'] === $owner && $item['key'] === $key) {
                throw new \LogicException("Duplicate metadata: $owner / $key");
            }
        }
        $metadata[] = ['owner' => $owner, 'key' => $key, 'value' => self::copyMetadata($value)];
    }

    /**
     * @param array<array-key, mixed> $value
     *
     * @return array<array-key, mixed>
     */
    private static function copyMetadata(array $value, int $depth = 0): array
    {
        if ($depth > 64) {
            throw new \InvalidArgumentException('Metadata is too deeply nested.');
        }
        $copy = [];
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $copy[$key] = self::copyMetadata($item, $depth + 1);
            } elseif (is_scalar($item) || $item === null) {
                $copy[$key] = $item;
            } else {
                throw new \InvalidArgumentException('Metadata must contain only scalar values, null or arrays.');
            }
        }

        return $copy;
    }

    private function ensureOpen(): void
    {
        if ($this->frozen) {
            throw new \LogicException('Application declarations are frozen.');
        }
    }
}
