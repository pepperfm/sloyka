<?php

declare(strict_types=1);

use Sloyka\Frontend\Pages\PageRegistry;
use Sloyka\Tests\Fixtures\Types\IndexProps;
use Sloyka\Tests\Fixtures\Types\ShowProps;

return static function (PageRegistry $pages): void {
    $pages->add('Tasks/Index', IndexProps::class);
    $pages->add('Tasks/Show', ShowProps::class);
    $pages->add('Literal');
};
