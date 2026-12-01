<?php

declare(strict_types=1);

namespace Sloyka\Frontend\Pages;

interface HasFlashDataContract
{
    /**
     * @param array<string, mixed>|string $key
     */
    public function flash(array|string $key, mixed $value = null): HasFlashDataContract;
}
