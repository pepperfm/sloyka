<?php

declare(strict_types=1);

namespace Framework\Tests\Fixtures\Frontend;

use Framework\Frontend\PageProps;

final class ExampleProps implements PageProps
{
    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['title' => '</script><img src=x onerror=alert(1)>', 'tasks' => [], 'nested' => ['ok' => true]];
    }
}
