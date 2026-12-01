<?php

declare(strict_types=1);

namespace Sloyka\Frontend;

use Sloyka\Frontend\Pages\PageResult;
use Sloyka\Core\Arrayable;

final class Page
{
    /**
     * @param array<string, mixed>|Arrayable $props
     */
    public static function render(string $component, array|Arrayable $props = []): PageResult
    {
        return new PageResult($component, $props);
    }
}
