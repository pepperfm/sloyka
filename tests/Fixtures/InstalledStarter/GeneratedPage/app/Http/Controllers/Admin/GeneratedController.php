<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use Framework\Frontend\Page;
use Framework\Frontend\PageResult;

final class GeneratedController
{
    public function __invoke(): PageResult
    {
        return Page::render('Admin/Generated');
    }
}
