<?php

declare(strict_types=1);

namespace Framework\Frontend;

/** Снимок экспортированных значений, не удерживает DTO или исходные references. */
final readonly class PageResult
{
    /** @var array<string, mixed> */
    public array $props;
    /** @var class-string<PageProps>|null */
    public ?string $propsClass;

    /** @param PageProps|array<string, mixed> $props */
    public function __construct(public string $component, PageProps|array $props = [])
    {
        $this->propsClass = $props instanceof PageProps ? $props::class : null;
        $this->props = PropsSerializer::export($props instanceof PageProps ? $props->toArray() : $props);
    }
}
