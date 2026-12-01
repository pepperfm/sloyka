<?php

declare(strict_types=1);

use Sloyka\Tooling\Style\BlockCommentsFixer;
use Sloyka\Tooling\Style\GlobalScriptClassesFixer;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/BlockCommentsFixer.php';
require __DIR__ . '/GlobalScriptClassesFixer.php';

$write = in_array('--fix', $argv ?? [], true);
$entrypoints = [
    'sloyka-installer/bin/sloyka',
    'sloyka-installer/templates/http/bake',
    'sloyka-installer/templates/vue/bake',
    'examples/tasks-current/bin/migrate',
    'examples/tasks-current/bin/types-generate',
];
$entrypointArguments = implode(' ', array_map(escapeshellarg(...), $entrypoints));

$lint = $write ? 'lint --fix' : 'lint';
$format = $write ? 'format' : 'format --test';
$commands = $write ? [$format, "$format $entrypointArguments"] : [];
foreach ([...$commands, $lint, "$lint $entrypointArguments"] as $command) {
    passthru("pun $command", $status);
    if ($status !== 0) {
        exit($status);
    }
}

exec('pun --no-agent list-files --command format --format json', $output, $status);
if ($status !== 0) {
    exit($status);
}

$paths = json_decode(implode("\n", $output), true, flags: JSON_THROW_ON_ERROR);
$failed = false;
$comments = new BlockCommentsFixer();
$classes = new GlobalScriptClassesFixer();
foreach ([...$paths, ...$entrypoints] as $path) {
    $source = file_get_contents($path);
    if ($source === false) {
        exit(1);
    }

    $fixed = $classes->fix($comments->fix($source));
    if ($fixed === $source) {
        continue;
    }

    if (!$write || file_put_contents($path, $fixed) === false) {
        fwrite(STDERR, "$path: Sloyka comment or global class style differs\n");
        $failed = true;
    }
}

if ($failed) {
    exit(1);
}

foreach ([$format, "$format $entrypointArguments"] as $command) {
    passthru("pun $command", $status);
    if ($status !== 0) {
        exit($status);
    }
}
