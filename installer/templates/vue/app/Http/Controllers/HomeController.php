<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Framework\Frontend\Page;
use Framework\Frontend\PageResult;

final class HomeController
{
    public function index(): PageResult
    {
        return Page::render('Welcome');
    }
}
