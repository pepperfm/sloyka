<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTO\DashboardProps;
use Sloyka\Frontend\Page;
use Sloyka\Frontend\Pages\PageResult;

final class HomeController
{
    public function index(): PageResult
    {
        return Page::render('Welcome');
    }

    public function show(string $name): PageResult
    {
        return Page::render('Dashboard', new DashboardProps($name));
    }
}
