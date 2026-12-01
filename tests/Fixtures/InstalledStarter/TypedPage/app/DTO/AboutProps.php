<?php

declare(strict_types=1);

namespace App\DTO;

use Sloyka\Core\Arrayable;

final readonly class AboutProps implements Arrayable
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
