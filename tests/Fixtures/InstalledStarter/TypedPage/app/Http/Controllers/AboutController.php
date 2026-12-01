<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTO\AboutProps;
use Framework\Frontend\Page;
use Framework\Frontend\PageResult;

final class AboutController
{
    public function show(string $name): PageResult
    {
        return Page::render('About', new AboutProps($name));
    }
}
