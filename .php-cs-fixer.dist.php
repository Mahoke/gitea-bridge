<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

return (new Config())
    ->setRules([
        '@PSR12' => true,
        'concat_space' => ['spacing' => 'none'],
        'no_unused_imports' => true,
    ])
    ->setUsingCache(false)
    ->setFinder((new Finder())->in([__DIR__.'/config', __DIR__.'/src', __DIR__.'/tests']));
