<?php

declare(strict_types=1);

namespace Framework\Frontend;

final class Page
{
    /** @param PageProps|array<string, mixed> $props */
    public static function render(string $component, PageProps|array $props = []): PageResult
    {
        return new PageResult($component, $props);
    }
}
