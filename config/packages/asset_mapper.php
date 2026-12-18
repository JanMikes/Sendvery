<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\App;

return App::config([
    'framework' => [
        'asset_mapper' => [
            'paths' => [
                'assets/',
            ],
        ],
    ],
    // Since Symfony 8.2 AssetMapper also resolves CSS `@import`s, and in debug
    // mode a missing one throws. assets/styles/app.css starts with
    // `@import "tailwindcss"`, which only disappears once `tailwind:build` has
    // run, and the PHPUnit job never builds Tailwind (no page test is about
    // CSS). Without this every rendered page 500s in tests. Missing imports are
    // still fatal in dev, where the Browser Smoke job runs on built assets.
    'when@test' => [
        'framework' => [
            'asset_mapper' => [
                'missing_import_mode' => 'warn',
            ],
        ],
    ],
]);
