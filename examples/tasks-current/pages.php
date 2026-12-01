<?php

declare(strict_types=1);

use Example\Tasks\IndexProps;
use Example\Tasks\ShowProps;
use Sloyka\Frontend\Pages\PageRegistry;

return static function (PageRegistry $pages): void {
    $pages->add('Tasks/Index', IndexProps::class);
    $pages->add('Tasks/Show', ShowProps::class);
};
