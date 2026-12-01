<?php

declare(strict_types=1);

use Sloyka\Frontend\Page;
use Sloyka\Frontend\PageFlash;
use Sloyka\Frontend\PageNavigation;
use Sloyka\Frontend\PagePropsContract;
use Sloyka\Frontend\PageResult;
use Sloyka\Frontend\PropsSerializer;
use Sloyka\Http\FlashScope;

/**
 * @param array<string, mixed>|PagePropsContract $props
 *
 * @return ($component is null ? PageFlash : PageResult)
 */
function page(?string $component = null, array|PagePropsContract $props = []): PageFlash|PageResult
{
    return $component === null ? new PageFlash() : Page::render($component, $props);
}

/**
 * @param array<string, mixed> $parameters
 */
function to_route(string $name, array $parameters = []): PageNavigation
{
    return new PageNavigation($name, $parameters);
}

function back(string $fallback = '/'): PageNavigation
{
    return new PageNavigation(fallback: $fallback);
}

function flash(mixed $key, mixed $value = null): void
{
    if (func_num_args() === 1) {
        $data = is_array($key) ? $key : ['value' => $key];
    } elseif (is_string($key)) {
        $data = [$key => $value];
    } else {
        throw new \InvalidArgumentException('Flash key must be a string.');
    }

    FlashScope::add(PropsSerializer::export($data));
}
