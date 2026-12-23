<?php

namespace Deployer;

use RuntimeException;

require_once __DIR__ . '/../../helpers/general.php';

set('key_languages', ['nl_NL']);

// Update the version and the checksum (published with each wp-cli release) together.
set('key_wp_cli_version', '3.0.1');
set('key_wp_cli_sha512', '1483f4d6e463633adf961044b8dee3d231e74a5b44351cc37705ae42d48314262bd8f026218347211fab8b515d270f678d9665b97359de90c050403c70b6b66d');
set('key_wp_cli_url', 'https://github.com/wp-cli/wp-cli/releases/download/v{{key_wp_cli_version}}/wp-cli-{{key_wp_cli_version}}.phar');

/**
 * Path of a verified wp-cli on the server, downloaded once per version. It runs
 * with the production database credentials, hence the pinned checksum.
 */
function key_wp_cli(): string
{
    $phar = '{{deploy_path}}/.dep/wp-cli-{{key_wp_cli_version}}.phar';
    if (key_wp_cli_is_valid($phar)) {
        return $phar;
    }

    run("mkdir -p {{deploy_path}}/.dep && curl -fsSL -o $phar.tmp " . quote(get('key_wp_cli_url')));
    if (!key_wp_cli_is_valid("$phar.tmp")) {
        run("rm -f $phar.tmp");
        throw new RuntimeException('The wp-cli download does not match the checksum in key_wp_cli_sha512.');
    }
    run("mv $phar.tmp $phar");

    return $phar;
}

function key_wp_cli_is_valid(string $phar): bool
{
    // Hash with PHP: sha512sum does not exist on every platform.
    return test("[ -f $phar ] && [ \"$({{bin/php}} -r 'echo hash_file(\"sha512\", \$argv[1]);' $phar)\" = {{key_wp_cli_sha512}} ]");
}

desc(key_label('Install WordPress core/plugin/theme languages via wp-cli'));
task('key:install:languages', function () {
    $languages = get('key_languages');
    if (empty($languages)) {
        info(key_label('⏭️ Skipping — no languages configured in key_languages'));
        return;
    }

    $wp = 'cd {{release_or_current_path}} && {{bin/php}} ' . key_wp_cli();
    foreach ($languages as $language) {
        info(key_label("Installing language \"$language\""));
        $arg = quote($language);
        run("$wp language core install $arg");
        run("$wp language plugin install --all $arg");
        run("$wp language theme install --all $arg");
    }
});
