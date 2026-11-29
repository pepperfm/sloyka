<?php

declare(strict_types=1);

use Framework\Frontend\PageRegistry;
use Framework\Tests\Fixtures\Frontend\ExampleProps;

return static function (PageRegistry $pages): void {
    $pages->add('Tasks/Index', ExampleProps::class);
    $pages->add('Tasks/Show');
};
