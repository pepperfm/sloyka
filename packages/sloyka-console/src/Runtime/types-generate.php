<?php

declare(strict_types=1);

use Sloyka\Types\ContractGenerator;
use Sloyka\Types\Exports\ExportSelection;
use Sloyka\Types\Generation\GeneratedFiles;

$root = getcwd() ?: throw new \RuntimeException('Cannot determine application directory.');
$autoload = "$root/vendor/autoload.php";
if (!is_file($autoload)) {
    fwrite(STDERR, "Run composer install in your project.\n");
    exit(1);
}
require $autoload;
if (!class_exists(ContractGenerator::class)) {
    fwrite(STDERR, "The sloyka-types package is not installed. Run composer install.\n");
    exit(1);
}
if (
    !isset($argc, $argv)
    || $argc > 2
    || ($argc === 2 && $argv[1] !== '--check')
) {
    fwrite(STDERR, "Usage: php bake types:generate [--check]\n");
    exit(1);
}
try {
    $selection = require "$root/type-exports.php";
    if (!$selection instanceof ExportSelection) {
        throw new \LogicException('Expected ExportSelection.');
    }
    $snapshot = (require "$root/bootstrap/app.php")->declare();
    $files = new ContractGenerator()->generate($snapshot, $selection);
    new GeneratedFiles()->synchronize($root, $files, $argc === 2, relativeDirectory: 'resources/js/generated');
    fwrite(STDOUT, $argc === 2 ? "Generated contracts are current.\n" : "Generated contracts are current or updated.\n");
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
