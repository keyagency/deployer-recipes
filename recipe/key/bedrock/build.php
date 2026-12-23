<?php

namespace Deployer;

require_once __DIR__ . '/../../helpers/worktree.php';

set('key_bedrock_theme', '');
// Lazy: derived from key_bedrock_theme; override for a non-standard layout.
set('key_bedrock_theme_path', fn () => 'web/app/themes/' . get('key_bedrock_theme'));
/**
 * Build artifacts to upload, relative to the theme path.
 * Trailing slash = directory, no slash = single file (same convention as the sync tasks).
 */
set('key_build_uploads', ['assets/js/', 'style.css']);

function key_bedrock_upload_directory(string $theme, string $path): void
{
    // Only the sub-path is quoted, so the shell still expands a leading ~ in the deploy path.
    run('mkdir -p {{release_or_current_path}}/' . quote("$theme/$path"));
}

desc(key_label('Build theme resources locally and upload them to the server'));
task('key:build:resources', function () {
    if (get('key_bedrock_theme') === '') {
        warning(key_label("Skipping: set('key_bedrock_theme', '<theme folder>') to enable key:build:resources"));
        return;
    }

    key_build_in_worktree(function (string $dir) {
        $theme = get('key_bedrock_theme_path');

        info(key_label('Building resources'));
        runLocally('cd ' . quote("$dir/$theme") . ' && {{key_build_command}}');

        foreach (get('key_build_uploads') as $path) {
            info(key_label("Uploading $path"));
            if (str_ends_with($path, '/')) {
                key_bedrock_upload_directory($theme, $path);
            }
            upload("$dir/$theme/$path", "{{release_or_current_path}}/$theme/$path");
        }
    });
});
