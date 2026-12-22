<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths(array_values(array_filter([__DIR__.'/bin/lazysymfony', __DIR__.'/src', __DIR__.'/tests'], file_exists(...))))
    // No argument: the target PHP version is read from the "php" constraint in composer.json.
    ->withPhpSets()
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        privatization: true,
        codingStyle: true,
        symfonyCodeQuality: true,
    )
    ->withAttributesSets(symfony: true, phpunit: true)
    ->withComposerBased(symfony: true, phpunit: true)
    ->withImportNames(importShortClasses: false, removeUnusedImports: true);
