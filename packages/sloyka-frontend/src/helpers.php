<?php

declare(strict_types=1);

use Sloyka\Frontend\Page;
use Sloyka\Frontend\Pages\PageFlash;
use Sloyka\Frontend\Pages\PageNavigation;
use Sloyka\Core\Arrayable;
use Sloyka\Frontend\Pages\PageResult;
use Sloyka\Frontend\Pages\PropsSerializer;
use Sloyka\Http\Flash\FlashScope;

/**
 * @param array<string, mixed>|Arrayable $props
 *
 * @return ($component is null ? PageFlash : PageResult)
 */
function page(?string $component = null, array|Arrayable $props = []): PageFlash|PageResult
{
    return $component === null ? new PageFlash() : Page::render($component, $props);
}

/**
 * @param array<string, mixed> $parameters
 */
function toRoute(string $name, array $parameters = []): PageNavigation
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
