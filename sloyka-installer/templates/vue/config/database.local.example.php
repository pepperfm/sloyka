<?php

declare(strict_types=1);

/* Local runtime credentials only. Never commit database.local.php. */
/* For migration owner credentials use a separate explicit process environment. */
return [
    'name' => '',
    'user' => '',
    'password' => '',
    'host' => '127.0.0.1',
    'socket' => null,
    'port' => '5432',
];
