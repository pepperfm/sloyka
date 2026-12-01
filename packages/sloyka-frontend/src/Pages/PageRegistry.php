<?php

declare(strict_types=1);

namespace Sloyka\Frontend\Pages;

use Sloyka\Core\Arrayable;

/*
 * Одноразовая декларация и frozen snapshot для runtime и metadata.
 */
final class PageRegistry
{
    /**
     * @var array<string, class-string<Arrayable>|null>
     */
    private array $pages = [];

    private bool $frozen = false;

    private function __clone()
    {
    }

    /**
     * @param class-string<Arrayable>|null $propsClass null означает явный literal map
     */
    public function add(string $component, ?string $propsClass = null): void
    {
        if ($this->frozen) {
            throw new \LogicException('Page registry is frozen.');
        }
        if (
            preg_match('~^[A-Za-z][A-Za-z0-9_-]*(?:/[A-Za-z][A-Za-z0-9_-]*)*$~D', $component) !== 1
            || array_key_exists($component, $this->pages)
        ) {
            throw new \InvalidArgumentException('Invalid or duplicate page declaration.');
        }
        if ($propsClass !== null) {
            if (!class_exists($propsClass) || !is_subclass_of($propsClass, Arrayable::class)) {
                throw new \InvalidArgumentException('Invalid or duplicate page declaration.');
            }
            $reflection = new \ReflectionClass($propsClass);
            if ($reflection->isAbstract()) {
                throw new \InvalidArgumentException('Invalid or duplicate page declaration.');
            }
            $propsClass = $reflection->getName();
        }
        $this->pages[$component] = $propsClass;
    }

    /**
     * @internal
     */
    public function freeze(): void
    {
        $this->frozen = true;
    }

    /**
     * @return list<array{component: string, propsClass: class-string<Arrayable>|null}>
     */
    public function metadata(): array
    {
        $result = [];
        foreach ($this->pages as $component => $propsClass) {
            $result[] = ['component' => $component, 'propsClass' => $propsClass];
        }
        return $result;
    }

    public function assertPage(PageResult $page): void
    {
        if (
            !$this->frozen
            || !array_key_exists($page->component, $this->pages)
            || $this->pages[$page->component] !== $page->propsClass
        ) {
            throw new \LogicException('Unknown page or mismatched props contract.');
        }
    }
}
