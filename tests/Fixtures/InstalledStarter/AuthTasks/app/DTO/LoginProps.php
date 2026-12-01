<?php

declare(strict_types=1);

namespace App\DTO;

use Sloyka\Core\Arrayable;

final readonly class LoginProps implements Arrayable
{
    public function __construct(public string $loginToken)
    {
    }

    /**
     * @return array{loginToken: string}
     */
    public function toArray(): array
    {
        return ['loginToken' => $this->loginToken];
    }
}
