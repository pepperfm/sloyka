<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;

/* Isolated PSR-4 mapping for the consumer layout; not a runtime loader. */
$loader = new ClassLoader();
$loader->addPsr4('App\\', __DIR__ . '/app');
$loader->register();

return $loader;
