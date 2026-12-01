<?php

declare(strict_types=1);

use App\DTO\AboutProps;
use Framework\Frontend\PageRegistry;

return static function (PageRegistry $pages): void {
    $pages->add('Welcome');
    $pages->add('About', AboutProps::class);
};
