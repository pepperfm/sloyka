<?php

declare(strict_types=1);

use Framework\Frontend\PageRegistry;
use M3\Probe\WireIndex;
use M3\Probe\WireShow;

require_once __DIR__ . '/WireContracts.php';

return static function (PageRegistry $pages): void {
    $pages->add('Tasks/Index', WireIndex::class);
    $pages->add('Tasks/Show', WireShow::class);
};
