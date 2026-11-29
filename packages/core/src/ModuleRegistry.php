<?php

declare(strict_types=1);

namespace Framework\Core;

use InvalidArgumentException;
use LogicException;

/** Проверяет граф до запуска любой регистрации. */
final class ModuleRegistry
{
    /**
     * @param list<Module> $modules
     * @return list<array{id: string, dependencies: list<string>, module: Module}>
     */
    public function order(array $modules): array
    {
        $pending = [];
        foreach ($modules as $module) {
            $id = $module->id();
            if (trim($id) === '' || $id === ApplicationBuilder::USER_OWNER) {
                throw new InvalidArgumentException('Invalid module id: ' . $id);
            }
            $key = '#' . $id;
            if (isset($pending[$key])) {
                throw new LogicException('Duplicate module: ' . $id);
            }

            $dependencies = [];
            foreach ($module->dependencies() as $dependency) {
                $dependency = $this->validateDependency($dependency, $id);
                if ($dependency === $id || in_array($dependency, $dependencies, true)) {
                    throw new LogicException('Self or duplicate dependency: ' . $id . ' -> ' . $dependency);
                }
                $dependencies[] = $dependency;
            }
            $pending[$key] = ['id' => $id, 'dependencies' => $dependencies, 'module' => $module];
        }

        foreach ($pending as $entry) {
            foreach ($entry['dependencies'] as $dependency) {
                if (!isset($pending['#' . $dependency])) {
                    throw new LogicException('Missing dependency: ' . $entry['id'] . ' -> ' . $dependency);
                }
            }
        }

        $ordered = [];
        $resolved = [];
        while ($pending !== []) {
            foreach ($pending as $key => $entry) {
                if (array_diff($entry['dependencies'], $resolved) !== []) {
                    continue;
                }
                $ordered[] = $entry;
                $resolved[] = $entry['id'];
                unset($pending[$key]);
                continue 2;
            }

            $chain = [];
            $id = reset($pending)['id'];
            while (!in_array($id, $chain, true)) {
                $chain[] = $id;
                foreach ($pending['#' . $id]['dependencies'] as $dependency) {
                    if (isset($pending['#' . $dependency])) {
                        $id = $dependency;
                        continue 2;
                    }
                }
                throw new LogicException('Unresolvable module: ' . $id);
            }
            $chain[] = $id;
            throw new LogicException('Module dependency cycle: ' . implode(' -> ', $chain));
        }

        return $ordered;
    }

    private function validateDependency(mixed $dependency, string $id): string
    {
        if (!is_string($dependency) || trim($dependency) === '') {
            throw new InvalidArgumentException('Invalid dependency of module: ' . $id);
        }

        return $dependency;
    }
}
