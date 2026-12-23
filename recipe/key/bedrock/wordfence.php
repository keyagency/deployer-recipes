<?php

namespace Deployer;

require_once __DIR__ . '/../../helpers/general.php';

// Falls back to the former name of this option.
set('key_wordfence_waf_file', fn () => get('wordfence_waf_file', ''));

desc(key_label('Point the Wordfence WAF file at the current symlink'));
task('key:wordfence:fix-waf', function () {
    $file = get('key_wordfence_waf_file');

    // Only configured for hosts that use this Wordfence setup
    if (empty($file)) {
        info(key_label('Skipping: no WAF file configured in key_wordfence_waf_file'));
        return;
    }

    if (!test("[ -f $file ]")) {
        warning(key_label("Wordfence WAF file not found: $file"));
        return;
    }

    info(key_label('Replacing Wordfence hardcoded release path with "current" symlink...'));

    // PHP loads this file on every request, so check a copy before replacing it.
    run(implode("\n", [
        'set -e',
        "file=$file",
        'tmp=$(mktemp "$file.XXXXXX")',
        'trap \'rm -f "$tmp"\' EXIT',
        'cp -p "$file" "$tmp"',
        'sed -E "s#/releases/[0-9]+#/current#g" "$file" > "$tmp"',
        '{{bin/php}} -l "$tmp"',
        'mv "$tmp" "$file"',
    ]));
});
