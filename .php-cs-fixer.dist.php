<?php

declare(strict_types=1);

$finder = PhpCsFixer\Finder::create()
    ->in(array_filter([__DIR__ . '/packages', __DIR__ . '/tests', __DIR__ . '/examples'], 'is_dir'))
    ->name('types-generate')
    ->name('migrate')
    ->exclude(['vendor', 'cache', 'node_modules', 'build', '.cache']);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@PSR12' => true,
        'concat_space' => ['spacing' => 'one'],
        'declare_strict_types' => true,
        'array_syntax' => ['syntax' => 'short'],
    ])
    ->setCacheFile(__DIR__ . '/.cache/php-cs-fixer')
    ->setFinder($finder);
