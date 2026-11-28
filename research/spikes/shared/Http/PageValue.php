<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Http;

final readonly class PageValue
{
    public function __construct(public string $title) {}
}
