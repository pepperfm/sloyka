<?php

declare(strict_types=1);

namespace App\DTO;

use Sloyka\Frontend\PagePropsContract;

final readonly class DashboardProps implements PagePropsContract
{
    public function __construct(public string $name)
    {
    }

    /**
     * @return array{name: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name];
    }
}
