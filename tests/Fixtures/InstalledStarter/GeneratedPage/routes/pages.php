<?php

declare(strict_types=1);

use Sloyka\Frontend\Pages\PageRegistry;

return static function (PageRegistry $pages): void {
    $pages->add('Welcome');
    $pages->add('Admin/Generated');
};
