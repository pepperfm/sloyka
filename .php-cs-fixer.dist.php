<?php

declare(strict_types=1);

use Sloyka\Tooling\Style\BlockCommentsFixer;
use Sloyka\Tooling\Style\GlobalScriptClassesFixer;

require_once __DIR__ . '/tooling/php-style/BlockCommentsFixer.php';
require_once __DIR__ . '/tooling/php-style/GlobalScriptClassesFixer.php';

/* examples/tasks is the frozen Profile A2 source; never reformat it. */
$finder = PhpCsFixer\Finder::create()
    ->in([
        __DIR__ . '/packages',
        __DIR__ . '/tests',
        __DIR__ . '/examples/minimal-http',
        __DIR__ . '/examples/tasks-current',
        __DIR__ . '/installer',
        __DIR__ . '/tooling/php-style',
    ])
    ->append([__FILE__])
    ->name('types-generate')
    ->name('migrate')
    ->name('bake')
    ->name('sloyka')
    ->exclude(['vendor', 'cache', 'node_modules', 'build', '.cache']);

return (new PhpCsFixer\Config())
    ->registerCustomFixers([new BlockCommentsFixer(), new GlobalScriptClassesFixer()])
    ->setRiskyAllowed(true)
    ->setRules([
        '@PSR12' => true,
        'concat_space' => ['spacing' => 'one'],
        'declare_strict_types' => true,
        'array_syntax' => ['syntax' => 'short'],
        'global_namespace_import' => ['import_classes' => false],
        'no_unused_imports' => true,
        'single_line_comment_style' => false,
        'Sloyka/block_comments' => true,
        'Sloyka/global_script_classes' => true,
    ])
    ->setCacheFile(__DIR__ . '/.cache/php-cs-fixer')
    ->setFinder($finder);
