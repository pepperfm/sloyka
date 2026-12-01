<?php

declare(strict_types=1);

namespace App\DTO;

use Sloyka\Frontend\PageProps;

final readonly class DashboardProps implements PageProps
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
