<?php

declare(strict_types=1);

namespace Sloyka\Frontend;

/*
 * Явный контракт экспорта публичных props.
 */
interface PagePropsContract
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
