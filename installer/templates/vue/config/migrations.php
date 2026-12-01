<?php

declare(strict_types=1);

use Doctrine\Migrations\Configuration\Configuration;
use Doctrine\Migrations\Metadata\Storage\TableMetadataStorageConfiguration;

$configuration = new Configuration();
$configuration->addMigrationsDirectory('App\\Migrations', dirname(__DIR__) . '/database/migrations');
$configuration->setAllOrNothing(true);
$metadata = new TableMetadataStorageConfiguration();
$metadata->setTableName('sloyka_migrations.versions');
$configuration->setMetadataStorageConfiguration($metadata);

return $configuration;
