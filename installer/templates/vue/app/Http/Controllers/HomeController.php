<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Sloyka\Frontend\Page;
use Sloyka\Frontend\PageResult;

final class HomeController
{
    public function index(): PageResult
    {
        return Page::render('Welcome');
    }
}
