<?php

declare(strict_types=1);

namespace Sloyka\Frontend\Pages;

use Sloyka\Core\Arrayable;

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
     * @var class-string<Arrayable>|null
     */
    public ?string $propsClass;

    /**
     * @param array<string, mixed>|Arrayable $props
     */
    public function __construct(public string $component, array|Arrayable $props = [])
    {
        $this->propsClass = $props instanceof Arrayable ? $props::class : null;
        $this->props = PropsSerializer::export($props instanceof Arrayable ? $props->toArray() : $props);
    }

    /**
     * @param array<string, mixed>|string $key
     */
    public function flash(array|string $key, mixed $value = null): PageFlash
    {
        return new PageFlash($this)->flash($key, $value);
    }
}
