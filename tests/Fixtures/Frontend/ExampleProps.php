<?php

declare(strict_types=1);

namespace Sloyka\Tests\Fixtures\Frontend;

use Sloyka\Frontend\PagePropsContract;

final class ExampleProps implements PagePropsContract
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['title' => '</script><img src=x onerror=alert(1)>', 'tasks' => [], 'nested' => ['ok' => true]];
    }
}
