# WordPress (Bedrock)

```php
require 'vendor/keyagency/deployer-recipes/recipe/key/bedrock.php';

set('key_bedrock_theme', 'my-theme');
```

Loads Deployer's `common` recipe and the [shared recipe](../shared-recipe.md).
`.env`, `web/.htaccess` and `web/app/uploads` are shared between releases.

## Deploy order

`deploy:prepare` → `deploy:vendors` → `deploy:publish`

The Bedrock tasks below are not part of the deploy. Add the ones you need to
`deploy.php`:

```php
after('deploy:vendors', 'key:build:resources');
before('deploy:publish', 'key:install:languages');
after('deploy:symlink', 'key:wordfence:fix-waf');
```

`key:wordfence:fix-waf` must run after `deploy:symlink`, when `current` points at
the new release.

## Tasks

| Task | Description |
| --- | --- |
| `key:build:resources` | Builds the theme locally and uploads `key_build_uploads`, see [Building the frontend](../frontend-build.md). Skipped with a warning when `key_bedrock_theme` is not set. |
| `key:install:languages` | Installs the core, plugin and theme languages in `key_languages`. Downloads wp-cli once per version to `<deploy_path>/.dep/` and verifies its checksum. |
| `key:wordfence:fix-waf` | Replaces `/releases/<n>` with `/current` in Wordfence's WAF file, so the firewall keeps working after the next deploy. The result is checked with `php -l` before it replaces the file. |

## Configuration

<!-- AUTO-GENERATED: from recipe/key/bedrock/*.php -->

| Key | Default | Description |
| --- | --- | --- |
| `key_bedrock_theme` | `''` | Theme folder name; required for `key:build:resources`. |
| `key_bedrock_theme_path` | `web/app/themes/<key_bedrock_theme>` | Theme path, for a non-standard layout. |
| `key_build_uploads` | `['assets/js/', 'style.css']` | Files to upload, relative to the theme. A trailing slash is a directory. |
| `key_languages` | `['nl_NL']` | Languages to install. |
| `key_wp_cli_version` | `3.0.1` | wp-cli release to use. |
| `key_wp_cli_sha512` | checksum of that release | Change it together with the version. |
| `key_wp_cli_url` | the phar in wp-cli's GitHub releases | Download URL. |
| `key_wordfence_waf_file` | `wordfence_waf_file`, else `''` | Absolute path to the WAF file, e.g. `~/sites/example/shared/wordfence-waf.php`. Empty = the task is skipped. |

<!-- /AUTO-GENERATED -->

See also [Shared recipe](../shared-recipe.md#configuration) and
[Building the frontend](../frontend-build.md#configuration).
