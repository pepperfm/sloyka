<?php

declare(strict_types=1);

namespace Sloyka\Frontend;

/* Снимок экспортированных значений, не удерживает DTO или исходные references. */
final readonly class PageResult
{
    /**
     * @var array<string, mixed>
     */
    public array $props;

    /**
     * @var class-string<PageProps>|null
     */
    public ?string $propsClass;

    /**
     * @param array<string, mixed>|PageProps $props
     */
    public function __construct(public string $component, array|PageProps $props = [])
    {
        $this->propsClass = $props instanceof PageProps ? $props::class : null;
        $this->props = PropsSerializer::export($props instanceof PageProps ? $props->toArray() : $props);
    }
}
