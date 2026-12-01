<?php

declare(strict_types=1);

use Sloyka\Frontend\Pages\PageRegistry;
use Sloyka\Tests\Fixtures\Frontend\ExampleProps;

return static function (PageRegistry $pages): void {
    $pages->add('Tasks/Index', ExampleProps::class);
    $pages->add('Tasks/Show');
};
