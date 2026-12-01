<?php

declare(strict_types=1);

use App\IndexProps;
use App\ShowProps;
use Sloyka\Frontend\Pages\PageRegistry;

return static function (PageRegistry $pages): void {
    $pages->add('Welcome');
    $pages->add('Tasks/Index', IndexProps::class);
    $pages->add('Tasks/Show', ShowProps::class);
};
