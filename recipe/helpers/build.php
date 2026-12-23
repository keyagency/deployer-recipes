<?php

namespace Deployer;

use RuntimeException;

/**
 * Shared Vite build task for Laravel-based platforms (Laravel, Statamic):
 * builds frontend resources locally in a git worktree and uploads the
 * public/build output to the server.
 */

require_once __DIR__ . '/worktree.php';

// Variables from the remote .env that the build may read; * is a wildcard.
set('key_build_env', ['VITE_*', 'APP_NAME', 'APP_ENV', 'APP_URL', 'ASSET_URL']);

/**
 * Read only the key_build_env variables from the remote .env. Every npm package
 * can read the build's .env, so production secrets must stay on the server.
 */
function key_build_env(): string
{
    $names = [];
    foreach (get('key_build_env') as $name) {
        if (!preg_match('/^[A-Za-z0-9_*]+$/', $name)) {
            throw new RuntimeException("Invalid name '$name' in key_build_env: use letters, digits, _ and * only.");
        }
        $names[] = str_replace('*', '[A-Za-z0-9_]*', $name);
    }

    /**
     * VITE_X="${X}" needs X as well, and X may refer to another variable, so
     * repeat until no new references turn up.
     */
    do {
        $known = $names;
        $env = $names === [] ? '' : run(
            'grep -E ' . quote('^[[:space:]]*(export[[:space:]]+)?(' . implode('|', $names) . ')[[:space:]]*=')
            . ' {{deploy_path}}/shared/.env || [ $? -eq 1 ]'
        );
        preg_match_all('/(?<!\\\\)\$\{?([A-Za-z_][A-Za-z0-9_]*)/', $env, $matches);
        $names = array_values(array_unique([...$names, ...$matches[1]]));
    } while ($names !== $known);

    return $env;
}

desc(key_label('Build frontend resources locally and upload them to the server'));
task('key:build:resources', function () {
    key_build_in_worktree(function (string $dir) {
        // Build against the remote .env so Vite picks up production env vars, not local dev values.
        info(key_label('Reading the build variables from the remote .env'));
        file_put_contents("$dir/.env", key_build_env() . "\n");

        info(key_label('Building resources'));
        runLocally('cd ' . quote($dir) . ' && {{key_build_command}}');

        run('mkdir -p {{release_or_current_path}}/public/build');
        upload("$dir/public/build/", '{{release_or_current_path}}/public/build/');
    });
});

after('deploy:vendors', 'key:build:resources');
