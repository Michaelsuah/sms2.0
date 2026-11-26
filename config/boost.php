<?php

declare(strict_types=1);
use Laravel\Boost\Mcp\Tools\RecordRule;
use Laravel\Boost\Mcp\Tools\Tinker;

/*
| Laravel Boost (dev dependency only), Prompt 02 / ADR 0002.
| It is used only as a local MCP server inside the development app container.
| - Write-capable tools are excluded: Tinker runs arbitrary PHP, and RecordRule writes .ai/rules
|   outside the governed .claude/rules set.
| - Project rules and guidelines are off. This project's rules live in CLAUDE.md and .claude/rules.
| - boost:install / boost:update must not be run: they rewrite CLAUDE.md and the agent skills.
| Boost is not installed in production builds (composer install --no-dev).
*/

return [

    // Off unless the environment turns it on. Only the dev app container sets BOOST_ENABLED=true (compose.dev.yaml).
    'enabled' => env('BOOST_ENABLED', false),

    'rules' => [
        'enabled' => false,
        'scoped_guidelines' => false,
    ],

    'guidelines' => [
        'exclude' => [],
    ],

    'skills' => [
        'exclude' => [],
    ],

    'mcp' => [
        'tools' => [
            'exclude' => [
                Tinker::class,
                RecordRule::class,
            ],
        ],
    ],

    'executable_paths' => [
        'php' => env('BOOST_PHP_EXECUTABLE_PATH'),
        'composer' => env('BOOST_COMPOSER_EXECUTABLE_PATH'),
        'npm' => env('BOOST_NPM_EXECUTABLE_PATH'),
        'vendor_bin' => env('BOOST_VENDOR_BIN_EXECUTABLE_PATH'),
        'current_directory' => env('BOOST_CURRENT_DIRECTORY_EXECUTABLE_PATH'),
    ],

    // Off: it registers an unauthenticated POST /_boost/browser-logs route and injects a script into pages.
    'browser_logs_watcher' => env('BOOST_BROWSER_LOGS_WATCHER', false),

    'browser_log_levels' => explode(',', env('BOOST_BROWSER_LOG_LEVELS', 'error,warning,info,debug')),

];
