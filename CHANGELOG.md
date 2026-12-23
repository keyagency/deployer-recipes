# Changelog

All notable changes to this package are documented here. This project follows
[Semantic Versioning](https://semver.org/).

## [1.3.0] - 2026-12-23

### Added

- `key_healthcheck_rollback` (default `true`): a failed `key:healthcheck` during
  a deploy runs `rollback`. Database migrations are not reverted.
- `key_healthcheck_timeout` (default `30` seconds per attempt, was fixed at 5).
- `key_build_env`: the variables from the remote `.env` that
  `key:build:resources` can read.
- `key_wp_cli_version`, `key_wp_cli_sha512` and `key_wp_cli_url`.
- CI runs PHP 8.5, PHPStan and `composer audit`; the release workflow runs all
  checks before it publishes.

### Changed

- **Breaking:** the build `.env` holds only the `key_build_env` variables and the
  variables they refer to, instead of the full remote `.env`.
- **Breaking:** the default `key_build_command` is
  `yarn install --frozen-lockfile && yarn build`.
- The Bedrock `key:build:resources` task builds the deployed commit in a
  temporary worktree instead of the local working directory.
- Every build uses its own temporary directory; `key_build_tmp_path` defaults to
  the system temp dir.
- Syncing remote to local asks before deleting local files (default: no).
- Sync backups are written to `.sync-backup/` locally and to
  `{{deploy_path}}/.dep/sync-backup/` on the server.
- Sync uses Deployer's `upload()` and `download()`, and compares files by size
  and modification time instead of by checksum.
- `key:notify:start` runs after `deploy:lock` instead of before `deploy`.
- Statamic runs `statamic:stache:clear` after `deploy:symlink`, before the
  healthcheck and the success notification.
- `wordfence_waf_file` is renamed to `key_wordfence_waf_file`; the former name
  still works.
- wp-cli is stored in `{{deploy_path}}/.dep/` instead of in the release.

### Removed

- The `git_tty` default; Deployer 8 has no such option.

### Fixed

- `key:build:resources` builds the commit in the server's `REVISION` file.
  With `--branch`, `--tag` or `--revision` it built the local `HEAD`.
- `key:asset:version` appended to the last line of a `.env` without a final
  newline. The file is now replaced in one step.
- `key_sync_backup` copied only the symlink of a shared directory on the server.
- `key:asset:version` and the Bedrock build work with a `deploy_path` that starts
  with `~`.
- Sync uses `identity_file`, `config_file` and `ssh_arguments` of the host.
- A deploy with a Slack webhook but without `application` no longer fails.
- Failed Slack notifications show a warning.
- `key:wordfence:fix-waf` validates the new file before it replaces the old one
  and uses `{{bin/php}}`.

## [1.2.1] - 2026-11-03

### Fixed

- The October CMS `deploy` task runs `tailor:migrate` right after
  `october:migrate` (`recipe/key/october.php`). `october:migrate` does not
  touch the Tailor tables, so a field added to a blueprint (by the theme or a
  plugin) got no column, and saving such an entry in the backend failed with
  "Unknown column". The task only adds columns; `tailor:prune` is not run.
  Projects that hooked their own `tailor:migrate` after `october:migrate` can
  remove it from their `deploy.php`.

## [1.2.0] - 2026-09-21

### Added

- `key:wordfence:fix-waf` rewrites the hardcoded `/releases/<n>` path in
  Wordfence's WAF bootstrap file to `/current` and runs `php -l` on the result
  (`recipe/key/bedrock/wordfence.php`). Wordfence writes an absolute release
  path when the firewall is enabled, so the firewall broke on the next deploy.
- `wordfence_waf_file` points at that file. The task skips when it is not set
  and warns when the file does not exist, so it is harmless on Bedrock hosts
  without Wordfence. Like the other Bedrock tasks it is not wired into the
  deploy flow; hook it after `deploy:publish` in your project's `deploy.php`.

## [1.1.3] - 2026-08-31

### Fixed

- `key:notify:failure` is registered before `deploy:unlock` on `deploy:failed`
  (`recipe/key.php`). Deployer stops the `deploy:failed` chain at the first
  task that exits non-zero, so an unreachable host made `deploy:unlock` fail
  and the Slack failure notification never ran.

## [1.1.2] - 2026-08-13

### Changed

- `key_healthcheck_expected_status` accepts an array of statuses next to a
  single status (`recipe/key.php`). `key:healthcheck` passes when the response
  matches any of them; with more than one status the warning and failure
  messages read `expected one of 200, 503`.

## [1.1.1] - 2026-07-20

### Fixed

- Remote source and backup checks in `recipe/helpers/sync.php` no longer quote
  the `{{current_path}}` placeholder, so a `deploy_path` starting with `~` is
  expanded by the remote shell again. Since 1.1.0 every path in
  `key:sync:content`, `key:sync:assets`, `key:sync:forms` and
  `key:sync:addons` was reported as "source does not exist" on such hosts, and
  `key_sync_backup` silently skipped remote backups.

### Added

- `key_remote_path()` builds remote paths below `{{current_path}}`, quoting
  only the sub-path (`recipe/helpers/sync.php`).

## [1.1.0] - 2026-07-14

### Added

- `key:healthcheck` logs an info line with the URL and HTTP status when the
  check succeeds (`recipe/key.php`). Without `key_healthcheck_url` the task
  stays silent.
- CI workflow `.github/workflows/tests.yml` runs the PHPUnit suite on push
  and pull request for PHP 8.3 and 8.4.
- `WrapperRecipeTest` asserts that the `key:notify:start` and
  `key:healthcheck` hooks survive the `deploy` task redefinition in the
  platform wrappers.
- October CMS `key:asset:version` task writes the first 8 characters of the
  deployed commit as `ASSET_VERSION` to the shared `.env`; part of the
  `deploy` task (`recipe/key/october.php`).
- `artisan:view:clear` runs in the October CMS `deploy` task
  (`recipe/key/october.php`).

### Changed

- The Laravel and Statamic `key:build:resources` task lives in a shared
  `recipe/helpers/build.php`; `recipe/key/laravel/build.php` and
  `recipe/key/statamic/build.php` are removed.
- `key_refresh_statamic_cache()` and `key_refresh_october_cache()` are
  replaced by a shared `key_refresh_cache()` (`recipe/helpers/sync.php`).
- PHPUnit is upgraded to `^12`.
- The PHP requirement is `^8.3` instead of `>=8.3` (`composer.json`).

### Fixed

- Shell commands in the sync helpers and the Bedrock build task quote their
  paths (`recipe/helpers/sync.php`, `recipe/key/bedrock/build.php`).
- `key_env()` follows dotenv semantics: the last assignment wins and
  unquoted values lose their inline comment (`recipe/key.php`).
- `testConfigDefaults` asserts the current `key_slack_text` default
  (`tests/KeyRecipeTest.php`).
- `testSlackNotifyDoesNotThrowWhenWebhookUnreachable` sets the `alias`
  placeholder used by `key_slack_text` (`tests/KeyRecipeTest.php`).

## [1.0.10] - 2026-06-18

### Added

- October CMS `deploy` task (`recipe/key/october.php`): `deploy:prepare`,
  `system:update`, `deploy:vendors`, `october:migrate`, `october:mirror`,
  `artisan:cache:clear`, `artisan:config:clear`, `deploy:publish`.
- `october:migrate` and `october:mirror` tasks run `artisan october:migrate`
  and `artisan october:mirror` in the release (`recipe/key/october.php`).
- `system:update` task writes `VERSION=<revision>` to `.version` in the release
  from Deployer's `REVISION` file (`recipe/key/october.php`).

## [1.0.9] - 2026-06-17

### Fixed

- The Statamic `deploy` task runs `artisan:migrate` before `deploy:publish`
  (`recipe/key/statamic.php`).

## [1.0.8] - 2026-06-17

### Added

- `deploy:unlock` runs after `deploy:failed` on every platform
  (`recipe/key.php`).

### Changed

- `key:build:resources` is wired into the deploy flow for Laravel and Statamic
  via `after('deploy:vendors', 'key:build:resources')`.
- The Statamic `deploy` task is overridden to drop `statamic:stache:warm`;
  `statamic:stache:clear` is kept and moved after `deploy:publish`.

## [1.0.6] - 2026-06-15

### Added

- Laravel `key:build:resources` task (`recipe/key/laravel/build.php`): builds
  the frontend locally in a temporary git worktree (using the remote `.env`)
  and uploads `public/build/` to the server. Configurable via
  `key_build_tmp_path` and `key_build_command`.

## [1.0.5] - 2026-06-12

### Changed

- The release workflow authenticates with the `RELEASE_TOKEN` secret when
  available, so releases are authored by that account, and replaces an
  existing release when the same tag is pushed again.

## [1.0.4] - 2026-06-12

### Added

- WordPress (Bedrock) wrapper `recipe/key/bedrock.php` with Bedrock shared
  files/dirs defaults, a deploy flow that includes `deploy:vendors`, and two
  tasks: `key:build:resources` (builds the theme configured via
  `key_bedrock_theme` locally and uploads the `key_build_uploads` artifacts)
  and `key:install:languages` (installs the `key_languages` via wp-cli).
  Neither task is wired into the deploy flow.
- Deployer defaults on every platform: `git_tty` (`true`), `writable_mode`
  (`'skip'`) and `allow_anonymous_stats` (`false`).
- `key_platform`: set by each wrapper recipe (`LARAVEL`, `STATAMIC`,
  `OCTOBER CMS`, `BEDROCK`) and used to prefix task descriptions and log output
  via the new `key_label()` helper in `recipe/helpers/general.php`.

### Changed

- **Breaking:** `key_sync_map` is replaced by a `key_sync_<type>` option per
  sync type (Statamic: `key_sync_content`, `key_sync_assets`,
  `key_sync_forms`, `key_sync_addons`; October CMS: `key_sync_theme`,
  `key_sync_storage`). Each option is a flat list of paths: a trailing slash
  marks a directory, no trailing slash a single file. Paths can be appended
  with `add('key_sync_<type>', [...])` instead of redeclaring the full map.
- **Breaking:** `key_sync_map_has()` is renamed to `key_sync_has()`.
- The Statamic `key_sync_addons` option defaults to `['resources/addons/']`
  instead of empty.
- The shared helpers moved to `recipe/helpers/`: `recipe/sync.php` is now
  `recipe/helpers/sync.php`, and `key_label()` lives in
  `recipe/helpers/general.php`.
- The Statamic wrapper shares `public/assets` and `content` between releases
  via `shared_dirs`.

## [1.0.3] - 2026-06-11

### Added

- October CMS sync tasks: `key:sync:theme` (per-theme `content/` and `meta/`,
  themes configurable via `key_october_themes`) and `key:sync:storage`
  (`storage/app/uploads/` and `storage/app/media/`), with the same
  direction/overwrite prompts as the Statamic sync. The October CMS cache is
  cleared after each sync.
- `key_sync_excludes`: rsync exclude patterns (October CMS defaults to
  `['blocks.yaml']`).
- `key_sync_backup`: when enabled, the destination directory is copied to
  `<dir>-backup` before each sync — works for both October CMS and Statamic.
- Healthcheck retries: `key_healthcheck_retries` (default 3) and
  `key_healthcheck_pause` (default 5s), so one hiccup right after the release
  switch no longer fails the deploy.
- The Slack webhook is read from `KEY_SLACK_WEBHOOK` in the environment or the
  project's `.env`. An explicit `set('key_slack_webhook', ...)` takes
  precedence.

### Changed

- Extracted the shared sync helpers into `recipe/sync.php`;
  `recipe/key/statamic/sync.php` now only contains the Statamic map, tasks and
  cache refresh.

### Fixed

- Sync tasks now respect a non-default SSH port configured on the host and no
  longer require `remote_user` to be set (ssh config decides when it is empty).
- Sync types without configured paths in `key_sync_map` are skipped instead of
  being offered as a silent no-op (the default `addons` map ships empty).
- `key:build:resources` quotes the temporary path and branch for the shell, and
  its cleanup falls back to `rm -rf` plus `git worktree prune` so leftover or
  stale worktree state can never break the task.

## [1.0.2] - 2026-06-04

### Added

- Statamic content sync tasks: `key:sync:content` (optionally including forms,
  addons and assets), `key:sync:assets`, `key:sync:forms`, `key:sync:addons`.
  Rsync-based, with a single direction/overwrite/delete prompt and a Statamic
  cache refresh afterwards. Paths are configurable via `key_sync_map`, and
  sources that do not exist are skipped instead of failing the sync.

### Changed

- Split the Statamic recipe into per-feature files
  (`recipe/key/statamic/build.php`, `recipe/key/statamic/sync.php`) loaded by
  `recipe/key/statamic.php`.

## [1.0.1] - 2026-06-04

### Added

- Statamic wrapper: `key:build:resources` task — builds the frontend locally in
  a temporary git worktree (using the remote `.env`) and uploads `public/build/`
  to the server. Configurable via `key_build_tmp_path` and `key_build_command`.

### Changed

- **BREAKING:** Prefixed all custom config keys with `key_` to avoid collisions
  with Deployer's own options. Rename in your `deploy.php`:
  `slack_webhook` → `key_slack_webhook`, `slack_title` → `key_slack_title`,
  `slack_text` → `key_slack_text`, `healthcheck_url` → `key_healthcheck_url`,
  `healthcheck_expected_status` → `key_healthcheck_expected_status`.
  (Released as a patch because no projects depend on `1.0.0` yet.)

## [1.0.0] - 2026-06-04

### Added

- `recipe/key.php`: shared, platform-agnostic recipe with safe config defaults
  (no Slack webhook or healthcheck URL baked in).
- Slack notify tasks `key:notify:start`, `key:notify:success`,
  `key:notify:failure` — no-op when `slack_webhook` is empty.
- `key:healthcheck` task — verifies the deployed site's HTTP status after a
  successful deploy; no-op when `healthcheck_url` is empty.
- Deploy-flow hooks wiring the notify and healthcheck tasks into `deploy`,
  `deploy:success` and `deploy:failed`.
- Per-platform wrappers: `recipe/key/laravel.php`, `recipe/key/statamic.php`,
  `recipe/key/october.php`.
