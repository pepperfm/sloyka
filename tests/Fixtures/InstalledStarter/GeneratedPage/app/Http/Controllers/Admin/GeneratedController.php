<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use Sloyka\Frontend\Page;
use Sloyka\Frontend\Pages\PageResult;

final class GeneratedController
{
    public function __invoke(): PageResult
    {
        return Page::render('Admin/Generated');
    }
}
