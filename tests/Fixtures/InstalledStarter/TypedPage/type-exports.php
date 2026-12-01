<?php

declare(strict_types=1);

use App\DTO\AboutProps;
use Sloyka\Types\Exports\ExportSelection;

return new ExportSelection(
    types: [['class' => AboutProps::class, 'name' => 'AboutProps']],
    routes: ['home', 'about'],
    pages: [['component' => 'About', 'csrf' => false]],
);
