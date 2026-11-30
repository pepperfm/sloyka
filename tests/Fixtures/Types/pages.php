<?php

declare(strict_types=1);

use Framework\Frontend\PageRegistry;
use Framework\Tests\Fixtures\Types\IndexProps;
use Framework\Tests\Fixtures\Types\ShowProps;

return static function (PageRegistry $pages): void {
    $pages->add('Tasks/Index', IndexProps::class);
    $pages->add('Tasks/Show', ShowProps::class);
    $pages->add('Literal');
};
