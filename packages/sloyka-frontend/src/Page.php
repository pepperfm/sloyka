<?php

declare(strict_types=1);

namespace Sloyka\Frontend;

final class Page
{
    /**
     * @param array<string, mixed>|PageProps $props
     */
    public static function render(string $component, array|PageProps $props = []): PageResult
    {
        return new PageResult($component, $props);
    }
}
