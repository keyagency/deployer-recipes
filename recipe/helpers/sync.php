<?php

namespace Deployer;

/**
 * Shared rsync-based sync helpers, used by the per-platform sync recipes in
 * recipe/key/<platform>/sync.php. Each platform defines a key_sync_<type>
 * option per sync type (a flat list of paths; trailing slash = directory,
 * no slash = single file) and registers tasks on top of these. Projects can
 * append paths with add('key_sync_<type>', [...]).
 */

require_once __DIR__ . '/general.php';

set('key_sync_excludes', []);
set('key_sync_backup', false);

/**
 * Ask once for the sync direction, the overwrite confirmation when pushing to
 * remote, and whether to mirror deletions. Returns [$toLocal, $delete], or null if cancelled.
 */
function key_sync_prompt(string $label): ?array
{
    $remoteToLocal = '⬇️ REMOTE → LOCAL';
    $localToRemote = '⬆️ LOCAL → REMOTE (⚠️ this will overwrite remote ' . $label . '!)';
    $direction = askChoice('🔄️ Which direction do you want to sync?', [$remoteToLocal, $localToRemote], 0);

    if ($direction === $remoteToLocal) {
        $delete = askConfirmation('🗑️ Also delete local files that no longer exist on the server? (Default: NO)', false);
        return [true, $delete];
    }

    if (!askConfirmation('⚠️ Sync from LOCAL to REMOTE? This may overwrite remote files! (Default: NO)', false)) {
        writeln('<error>' . key_label('⚠️ Sync cancelled.') . '</error>');
        return null;
    }
    $delete = askConfirmation('🗑️ Also delete remote files that no longer exist locally? (Default: NO)', false);

    return [false, $delete];
}

/**
 * Refresh the platform cache after a sync by running the given artisan-style
 * command, locally or on the server.
 */
function key_refresh_cache(string $label, string $command, bool $toLocal = true): void
{
    info(key_label("⭐️ Refreshing $label cache..."));
    info($toLocal
        ? runLocally("php $command")
        : run('cd {{release_or_current_path}} && {{bin/php}} ' . $command));
}

/**
 * Build a shell-safe remote path below {{current_path}}. Only the sub-path is
 * quoted: the placeholder is expanded by Deployer after this string is built,
 * so quoting it too would also quote whatever it expands to and stop the
 * remote shell from expanding a leading ~ in the deploy path.
 */
function key_remote_path(string $path): string
{
    return '{{current_path}}/' . quote($path);
}

/**
 * Whether any paths are configured for the given sync type.
 */
function key_sync_has(string $type): bool
{
    return !empty(get("key_sync_$type", null));
}

/**
 * Sync a content type between the server and the local machine via rsync.
 * Pure executor: direction and delete are decided by the caller. Paths with a
 * trailing slash are directories and may mirror deletions; single files never do.
 */
function key_sync(string $type, bool $toLocal, bool $delete): void
{
    $paths = get("key_sync_$type", null);
    if ($paths === null) {
        writeln('<error>' . key_label("⚠️ Unknown sync type '$type'.") . '</error>');
        return;
    }
    if (empty($paths)) {
        info(key_label('⏭️ Skipping [' . strtoupper($type) . "] — no paths configured in key_sync_$type"));
        return;
    }

    foreach ($paths as $path) {
        $isDir = str_ends_with($path, '/');
        if ($isDir && get('key_sync_backup')) {
            key_sync_backup_destination($path, $toLocal);
        }
        key_rsync($type, $path, $toLocal, $isDir && $delete);
    }
}

/**
 * Copy the destination directory to a backup before it gets overwritten:
 * .sync-backup/ in the project locally, {{deploy_path}}/.dep/sync-backup/ on
 * the server. Skipped when the destination does not exist yet.
 */
function key_sync_backup_destination(string $path, bool $toLocal): void
{
    $dir = rtrim($path, '/');

    if ($toLocal) {
        $local = getcwd() . '/' . $dir;
        if (!is_dir($local)) {
            return;
        }
        $backupRoot = getcwd() . '/.sync-backup';
        $backup = quote("$backupRoot/$dir/");
        info(key_label("🛟 Backing up local $dir to .sync-backup/$dir"));
        runLocally("mkdir -p $backup && echo '*' > " . quote("$backupRoot/.gitignore"));
        runLocally('rsync -a --delete ' . quote("$local/") . " $backup");
        return;
    }

    $remoteDir = key_remote_path($dir);
    if (!test("[ -d $remoteDir ]")) {
        return;
    }
    $backup = '{{deploy_path}}/.dep/sync-backup/' . quote($dir);
    info(key_label("🛟 Backing up remote $dir to {{deploy_path}}/.dep/sync-backup/$dir"));
    // The trailing /. copies the contents: a shared dir is a symlink, which cp -a would copy as a link.
    run("rm -rf $backup.tmp && mkdir -p $backup.tmp && cp -a $remoteDir/. $backup.tmp/ && rm -rf $backup && mv $backup.tmp $backup");
}

/**
 * Sync a single path with rsync, skipping it when the source side does not
 * exist so a missing optional file/dir never fails the whole sync.
 */
function key_rsync(string $type, string $path, bool $toLocal, bool $delete): void
{
    $remote = "{{current_path}}/$path";
    $local = getcwd() . '/' . $path;

    $sourceExists = $toLocal ? test('[ -e ' . key_remote_path($path) . ' ]') : file_exists($local);
    if (!$sourceExists) {
        info(key_label('⏭️ Skipping [' . strtoupper($type) . ': ' . $path . '] — source does not exist'));
        return;
    }

    $options = array_map(fn ($exclude) => "--exclude=$exclude", (array) get('key_sync_excludes'));
    if ($delete) {
        $options[] = '--delete';
    }
    // -L copies what a symlink points at instead of the link itself.
    $config = ['flags' => '-azPL', 'options' => $options, 'display_stats' => true];

    info(key_label('⭐️ Syncing [' . strtoupper($type) . ': ' . $path . '] ' . ($toLocal ? 'FROM remote TO local' : 'FROM local TO remote')));
    if ($toLocal) {
        download($remote, $local, $config);
    } else {
        upload($local, $remote, $config);
    }
}
