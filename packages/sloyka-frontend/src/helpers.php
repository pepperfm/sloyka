<?php

declare(strict_types=1);

use Sloyka\Frontend\Page;
use Sloyka\Frontend\PagePropsContract;
use Sloyka\Frontend\PageResult;

/**
 * @param array<string, mixed>|PagePropsContract $props
 */
function page(string $component, array|PagePropsContract $props = []): PageResult
{
    return Page::render($component, $props);
}
