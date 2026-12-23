<?php

namespace Deployer;

use RuntimeException;

/**
 * Local frontend builds in a temporary git worktree of the deployed commit,
 * shared by the key:build:resources tasks.
 */

require_once __DIR__ . '/general.php';

set('key_build_tmp_path', sys_get_temp_dir());
set('key_build_command', 'yarn install --frozen-lockfile && yarn build');

/**
 * The commit on the server, so the assets always match the deployed code,
 * whatever is checked out locally and however the target was chosen
 * (--branch, --tag or --revision).
 */
function key_build_revision(): string
{
    $revision = trim(run('cat {{release_or_current_path}}/REVISION 2>/dev/null || true'));
    if (!preg_match('/^[0-9a-f]{40,64}$/', $revision)) {
        throw new RuntimeException('Cannot build: no valid REVISION file in the release, so the deployed commit is unknown.');
    }

    $exists = "git cat-file -e '$revision^{commit}' 2>/dev/null";
    runLocally("$exists || git fetch --quiet origin || true");
    runLocally("$exists || git fetch --quiet origin $revision");

    return $revision;
}

/**
 * Create a private, unique directory: a fixed name would let two projects that
 * deploy the same host alias at the same time overwrite each other's build.
 */
function key_build_directory(): string
{
    $alias = preg_replace('/[^\w.-]+/', '-', currentHost()->getAlias());
    $dir = get('key_build_tmp_path') . "/deployer-build-$alias-" . bin2hex(random_bytes(6));
    if (!mkdir($dir, 0700, true)) {
        throw new RuntimeException("Cannot create build directory $dir");
    }
    return $dir;
}

/**
 * Check out the deployed commit, pass its directory to $build and always clean up.
 */
function key_build_in_worktree(callable $build): void
{
    $revision = key_build_revision();
    $dir = key_build_directory();
    $dirArg = quote($dir);

    try {
        info(key_label('Checking out ' . substr($revision, 0, 8) . ' to a temporary directory'));
        runLocally("git worktree add --detach $dirArg $revision");
        $build($dir);
    } finally {
        // Fall back to rm -rf so cleanup itself can never fail the task.
        runLocally("git worktree remove --force $dirArg 2>/dev/null || rm -rf $dirArg");
        runLocally('git worktree prune');
    }
}
