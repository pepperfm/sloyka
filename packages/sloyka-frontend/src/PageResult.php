<?php

declare(strict_types=1);

namespace Sloyka\Frontend;

/*
 * Снимок экспортированных значений, не удерживает DTO или исходные references.
 */
final readonly class PageResult implements HasFlashDataContract
{
    /**
     * @var array<string, mixed>
     */
    public array $props;

    /**
     * @var class-string<PagePropsContract>|null
     */
    public ?string $propsClass;

    /**
     * @param array<string, mixed>|PagePropsContract $props
     */
    public function __construct(public string $component, array|PagePropsContract $props = [])
    {
        $this->propsClass = $props instanceof PagePropsContract ? $props::class : null;
        $this->props = PropsSerializer::export($props instanceof PagePropsContract ? $props->toArray() : $props);
    }

    /**
     * @param array<string, mixed>|string $key
     */
    public function flash(array|string $key, mixed $value = null): PageFlash
    {
        return new PageFlash($this)->flash($key, $value);
    }
}
