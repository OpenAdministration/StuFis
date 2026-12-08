<?php

declare(strict_types=1);

use Rector\Caching\ValueObject\Storage\FileCacheStorage;
use Rector\CodeQuality\Rector\FuncCall\CompactToVariablesRector;
use Rector\CodingStyle\Rector\ArrowFunction\ArrowFunctionDelegatingCallToFirstClassCallableRector;
use Rector\Config\RectorConfig;
use Rector\TypeDeclaration\Rector\ArrowFunction\AddArrowFunctionReturnTypeRector;
use Rector\TypeDeclaration\Rector\Closure\ClosureReturnTypeRector;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;
use RectorLaravel\Rector\Class_\CollectedByPropertyToCollectedByAttributeRector;
use RectorLaravel\Set\LaravelSetList;
use RectorLaravel\Set\LaravelSetProvider;

return RectorConfig::configure()
    ->withCache(
        // specify a path that works locally as well as on CI job runners
        cacheDirectory: '/tmp/rector',

        // ensure file system caching is used instead of in-memory
        cacheClass: FileCacheStorage::class
    )
    // Laravel version sets follow the installed framework (composer.lock), so they
    // never fall behind an upgrade the way a hard-coded UP_TO_LARAVEL_* level did.
    ->withSetProviders(LaravelSetProvider::class)
    ->withComposerBased(laravel: true)
    ->withSets([
        LaravelSetList::LARAVEL_CODE_QUALITY,
        LaravelSetList::LARAVEL_COLLECTION,
        LaravelSetList::LARAVEL_TYPE_DECLARATIONS,
        LaravelSetList::LARAVEL_IF_HELPERS,
        LaravelSetList::LARAVEL_TESTING,
    ])
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/bootstrap/app.php',
        __DIR__.'/bootstrap/providers.php',
        __DIR__.'/config',
        // __DIR__.'/lang', // translation arrays only — nothing for Rector to do
        // __DIR__.'/legacy',
        // __DIR__.'/public', // framework-generated bootstrap; leave untouched
        __DIR__.'/resources',
        __DIR__.'/routes',
        __DIR__.'/tests',
    ])
    ->withImportNames(importShortClasses: false, removeUnusedImports: true)
    ->withPhpSets() // defaults to the php version from composer
    ->withPreparedSets(codeQuality: true, deadCode: true, earlyReturn: true, carbon: true, typeDeclarations: true, typeDeclarationDocblocks: true)
    ->withSkip([
        // compact() is idiomatic in Laravel controllers; the explicit-array rewrite is
        // style-only and has an undefined-variable edge case. Keep compact().
        CompactToVariablesRector::class,
        // declare(strict_types=1) is a behavioral change (scalar coercion -> TypeError);
        // adopt deliberately with a green test suite, not via a blanket Rector run.
        SafeDeclareStrictTypesRector::class,
        // The adjacency-list trait's own newCollection() wins over #[CollectedBy], so the
        // BudgetItemCollection override has to stay a method.
        CollectedByPropertyToCollectedByAttributeRector::class => [__DIR__.'/app/Models/BudgetItem.php'],
        // Types a closure that returns a by-reference `use` variable from its initial value
        // (`: false`), which breaks as soon as the variable changes.
        ClosureReturnTypeRector::class => [__DIR__.'/tests/Pest/Accounting/FintsStatementResumeTest.php'],
        // Picks Pest\Mixins\Expectation for expect(), but Pest returns Pest\Expectation.
        AddArrowFunctionReturnTypeRector::class => [__DIR__.'/tests/Pest/BudgetPlan/BudgetPlanEditActionsTest.php'],
        // Pest binds dataset and hook closures to the test case; a first-class callable such as
        // budgetManager(...) is created from a function and cannot be rebound ("Cannot rebind
        // scope of closure created from function"), so `fn () => budgetManager()` has to stay.
        ArrowFunctionDelegatingCallToFirstClassCallableRector::class => [__DIR__.'/tests'],
    ]);
