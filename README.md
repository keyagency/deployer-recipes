# keyagency/deployer-recipes

Key Agency's shared [Deployer 8](https://deployer.org) recipes: a base `key`
recipe (Slack notifications + healthcheck) and per-platform wrappers with
build and content-sync tasks.

## Install

```bash
composer require --dev keyagency/deployer-recipes
```

## Supported platforms

Each platform has its own section below with everything you need: the require,
the tasks and the configuration.

| Platform | Section | Platform docs |
| --- | --- | --- |
| Laravel | [Laravel](#laravel) | [laravel.com/docs](https://laravel.com/docs) |
| Statamic | [Statamic](#statamic) | [statamic.dev](https://statamic.dev) |
| October CMS | [October CMS](#october-cms) | [docs.octobercms.com](https://docs.octobercms.com) |
| WordPress (Bedrock) | [WordPress (Bedrock)](#wordpress-bedrock) | [roots.io/bedrock/docs](https://roots.io/bedrock/docs/) |

Is your platform not listed? See [Adding a platform](#adding-a-platform).

## All platforms

Every wrapper loads Deployer's base recipe for that platform plus the shared
`key` recipe. In your project's `deploy.php`, require the wrapper for your
platform and define your project and host:

```php
<?php

namespace Deployer;

require 'vendor/keyagency/deployer-recipes/recipe/key/<platform>.php';

set('application', 'Example');
set('repository', 'git@github.com:example/example.git');

host('production')
    ->set('hostname', 'example.com')
    ->set('remote_user', 'deploy')
    ->set('deploy_path', '/var/www/example')
    ->set('branch', 'main');
```

Deploy with the Deployer version that this package installs:

```bash
vendor/bin/dep deploy production
```

> Do not use a globally installed `dep`: Deployer 7 cannot load these recipes.

The shared `key` recipe registers on every platform:

- `key:notify:start` / `key:notify:success` / `key:notify:failure` — Slack
  messages, wired into the deploy flow (`after deploy:lock`, `after deploy:success`,
  `after deploy:failed`). A Slack problem shows a warning and never stops the
  deploy.
- `key:healthcheck` — runs after `deploy:success` and fails the deploy if the
  HTTP status of `key_healthcheck_url` does not match
  `key_healthcheck_expected_status`, which holds a single status or an array
  of accepted statuses. A failed check during a deploy also puts the previous
  release back live. Database migrations are not reverted, so keep them
  compatible with the previous release or set `key_healthcheck_rollback` to
  `false`. Running the task by hand never rolls back.

It also runs `deploy:unlock` after `deploy:failed`, so a failed deploy never
leaves the release locked. `key:notify:failure` is registered before
`deploy:unlock`: Deployer stops the `deploy:failed` chain at the first task
that fails, and `deploy:unlock` fails whenever the host is unreachable.

To enable Slack notifications, add the webhook to your project's `.env`
(picked up automatically — no webhook means no notifications):

```dotenv
KEY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
```

A real environment variable `KEY_SLACK_WEBHOOK` (e.g. in CI) takes precedence
over the `.env` file, and an explicit `set('key_slack_webhook', ...)` in
`deploy.php` wins over both.

> No webhook URL is bundled in this package. Each project supplies its own, so
> installing the package never posts to anyone else's Slack.

All custom config keys are prefixed with `key_` to avoid collisions with
Deployer's own options. The shared recipe also sets a few Deployer defaults:
`writable_mode` (`'skip'`) and `allow_anonymous_stats` (`false`). Override them in your project's `deploy.php` when needed.

### Shared configuration

| Key | Default | Description |
| --- | --- | --- |
| `key_platform` | per wrapper (`LARAVEL`, `STATAMIC`, `OCTOBER CMS`, `BEDROCK`) | Label that prefixes task descriptions and log output, e.g. `[STATAMIC] Syncing ...`. |
| `key_slack_webhook` | `KEY_SLACK_WEBHOOK` from env/`.env`, else `''` | Slack incoming-webhook URL. Empty = notifications disabled. |
| `key_slack_title` | `application`, else `Project` | Slack message title. |
| `key_slack_text` | `Deploy of \`{{target}}\` to *{{alias}}* on \`{{hostname}}\`` | Slack message body. |
| `key_healthcheck_url` | `''` | URL to check after a successful deploy. Empty = disabled. |
| `key_healthcheck_expected_status` | `200` | Expected HTTP status: a single status (`200`) or an array of accepted statuses (`[200, 503]`, e.g. staging in maintenance mode). |
| `key_healthcheck_retries` | `3` | Attempts before the healthcheck fails the deploy. |
| `key_healthcheck_pause` | `5` | Seconds to wait between healthcheck attempts. |
| `key_healthcheck_timeout` | `30` | Seconds before a single attempt times out. |
| `key_healthcheck_rollback` | `true` | Put the previous release back live when the healthcheck fails during a deploy. |

## How syncing works

Statamic and October CMS ship `key:sync:*` tasks that rsync content between
the server and your machine. They are not wired into the deploy flow; call
them directly, e.g. `vendor/bin/dep key:sync:content production`.

- You are asked once for the direction (remote → local by default), for
  confirmation when pushing to remote, and whether to delete files that no
  longer exist on the source side (default: no).
- Every sync type has its own `key_sync_<type>` option holding a flat list of
  paths: a trailing slash marks a directory (which may mirror deletions and
  gets the optional backup), no trailing slash marks a single file (never
  deleted). Use Deployer's `add()` to append project-specific paths without
  redeclaring the defaults:

  ```php
  add('key_sync_content', ['resources/navigation/']);
  ```

- Sources that do not exist are skipped, types without configured paths are
  skipped entirely, and the SSH options of the host (port, identity file,
  config file, arguments) are used.
- With `key_sync_backup` enabled, the destination directory is copied
  before each sync: to `.sync-backup/<dir>` locally and to
  `<deploy_path>/.dep/sync-backup/<dir>` on the server. Only the latest backup
  is kept.

### Sync configuration

| Key | Default | Description |
| --- | --- | --- |
| `key_sync_<type>` | per platform | Paths to sync per type; see the platform sections for the available types and defaults. Extend with `add()` or override with `set()`. |
| `key_sync_excludes` | `[]` (October CMS: `['blocks.yaml']`) | Rsync exclude patterns applied to every sync. |
| `key_sync_backup` | `false` | Back up the destination dir before each sync. |

## Building the frontend

`key:build:resources` builds locally in a temporary git worktree of the deployed
commit (the `REVISION` file on the server), so local changes and the branch you
have checked out do not matter.

For Laravel and Statamic, the build gets a `.env` with only the variables in
`key_build_env`, plus the variables they refer to (`VITE_X="${X}"`). Other
production values stay on the server. Add what your project needs:

```php
add('key_build_env', ['MAPS_PUBLIC_KEY', 'SENTRY_*']);
```

The default build command needs an up-to-date `yarn.lock`. Override
`key_build_command` for npm, pnpm or a newer Yarn version.

## Laravel

```php
require 'vendor/keyagency/deployer-recipes/recipe/key/laravel.php';
```

Loads Deployer's `laravel` recipe plus the shared `key` recipe.

### Tasks

- `key:build:resources` — builds the frontend locally (in a temporary git
  worktree, see [Building the frontend](#building-the-frontend)) and uploads `public/build/` to the server.
  Wired into the deploy flow via `after('deploy:vendors', 'key:build:resources')`;
  override the `deploy` task to change or remove it.

### Configuration

| Key | Default | Description |
| --- | --- | --- |
| `key_build_tmp_path` | system temp dir | Dir in which each build gets its own temporary worktree. |
| `key_build_env` | `['VITE_*', 'APP_NAME', 'APP_ENV', 'APP_URL', 'ASSET_URL']` | Variables from the remote `.env` that the build can read; `*` is a wildcard. |
| `key_build_command` | `yarn install --frozen-lockfile && yarn build` | Local build command. |

## Statamic

```php
require 'vendor/keyagency/deployer-recipes/recipe/key/statamic.php';
```

Loads Deployer's `statamic` recipe plus the shared `key` recipe, and shares
`public/assets` and `content` between releases. The `deploy` task is overridden
to drop `statamic:stache:warm`; `statamic:stache:clear` is kept so new content
is picked up (the Stache lives in shared storage and the watcher is disabled in
production), but the slow warming is skipped and the Stache rebuilds lazily on
the next request, which avoids slow deploys on large sites. Make sure the
watcher is disabled in production (`STATAMIC_STACHE_WATCHER=auto`).

### Tasks

- `key:build:resources` — builds the frontend locally (in a temporary git
  worktree, see [Building the frontend](#building-the-frontend)) and uploads `public/build/` to the server.
  Wired into the deploy flow via `after('deploy:vendors', 'key:build:resources')`;
  override the `deploy` task to change or remove it.
- `key:sync:content` / `key:sync:assets` / `key:sync:forms` / `key:sync:addons`
  — see [How syncing works](#how-syncing-works). `key:sync:content` can also
  include forms, addons and assets in one run. After each sync the Statamic
  stache is refreshed.

### Configuration

| Key | Default | Description |
| --- | --- | --- |
| `key_build_tmp_path` | system temp dir | Dir in which each build gets its own temporary worktree. |
| `key_build_env` | `['VITE_*', 'APP_NAME', 'APP_ENV', 'APP_URL', 'ASSET_URL']` | Variables from the remote `.env` that the build can read; `*` is a wildcard. |
| `key_build_command` | `yarn install --frozen-lockfile && yarn build` | Local build command. |
| `key_sync_content` | `['content/', 'resources/users/', 'resources/sites.yaml', 'resources/preferences.yaml']` | Paths synced by `key:sync:content`. |
| `key_sync_assets` | `['public/assets/']` | Paths synced by `key:sync:assets`. |
| `key_sync_forms` | `['resources/forms/', 'resources/blueprints/forms/']` | Paths synced by `key:sync:forms`. |
| `key_sync_addons` | `['resources/addons/']` | Paths synced by `key:sync:addons`. |

## October CMS

```php
require 'vendor/keyagency/deployer-recipes/recipe/key/october.php';
```

Loads Deployer's `laravel` recipe (October CMS is built on Laravel) plus the
shared `key` recipe. The `deploy` task is overridden to run the October CMS
migrations (`october:migrate` and `tailor:migrate`) and mirror plugin and module assets into
`public/` (`october:mirror`) before publishing, and to write the deployed git
revision to `.version` (`system:update`).

### Tasks

- `october:migrate` / `october:mirror` — run `artisan october:migrate` and
  `artisan october:mirror` in the release. Part of the overridden `deploy` task.
- `tailor:migrate` — runs `artisan tailor:migrate` in the release, right after
  `october:migrate`. `october:migrate` does not touch the Tailor tables, so
  without it a new blueprint field has no column and saving the entry fails
  with "Unknown column". Only adds columns; `tailor:prune` is not run. Part of
  the `deploy` task.
- `system:update` — writes `VERSION=<revision>` to `.version` in the release,
  read from Deployer's `REVISION` file. Part of the `deploy` task.
- `key:asset:version` — writes the first 8 characters of the deployed commit
  as `ASSET_VERSION=<sha>` to the shared `.env`, for cache busting asset URLs
  with `?v=<sha>`. Part of the `deploy` task; skips with a warning when the
  `REVISION` file is missing.
- `key:sync:theme` / `key:sync:storage` — see
  [How syncing works](#how-syncing-works). `theme` syncs
  `themes/<theme>/content/` and `themes/<theme>/meta/` for every theme in
  `key_october_themes`; `storage` syncs `storage/app/uploads/` and
  `storage/app/media/`. `blocks.yaml` is excluded by default. After each sync
  the October CMS cache is cleared.

To sync an extra theme, only the theme list needs to change:

```php
set('key_october_themes', ['default', 'second-theme']);
```

### Configuration

| Key | Default | Description |
| --- | --- | --- |
| `key_october_themes` | `['default']` | Themes whose `content/` and `meta/` are synced by `key:sync:theme`. |
| `key_sync_theme` | derived from `key_october_themes` | Paths synced by `key:sync:theme`. Set the themes before calling `add('key_sync_theme', ...)`. |
| `key_sync_storage` | `['storage/app/uploads/', 'storage/app/media/']` | Paths synced by `key:sync:storage`. |

## WordPress (Bedrock)

```php
require 'vendor/keyagency/deployer-recipes/recipe/key/bedrock.php';

set('key_bedrock_theme', 'my-theme');
```

Loads Deployer's `common` recipe (with `deploy:vendors` in the deploy flow,
since Bedrock is composer-based) plus the shared `key` recipe, and shares
`.env`, `web/.htaccess` and `web/app/uploads` between releases.

### Tasks

- `key:build:resources` — runs `key_build_command` in a temporary worktree (see
  [Building the frontend](#building-the-frontend)), in
  `web/app/themes/<key_bedrock_theme>` and uploads the build artifacts from
  `key_build_uploads` (default `assets/js/` and `style.css`) to the same theme
  path on the server. Skips with a warning when `key_bedrock_theme` is not set.
- `key:install:languages` — installs the core, plugin and theme languages for
  every language in `key_languages`. Downloads wp-cli once per version to
  `<deploy_path>/.dep/` and verifies its checksum.
- `key:wordfence:fix-waf` — rewrites the hardcoded `/releases/<n>` path in
  Wordfence's WAF bootstrap file to `/current`, so the firewall keeps working
  after the next deploy. The result is checked with `php -l` before it replaces
  the file. Skips when `key_wordfence_waf_file` is not set and warns when the file does not exist.

None of these tasks is wired into the deploy flow; call them directly or wire
them in your project's `deploy.php`:

```php
after('deploy:vendors', 'key:build:resources');
before('deploy:publish', 'key:install:languages');
after('deploy:symlink', 'key:wordfence:fix-waf');
```

`key:wordfence:fix-waf` must run after the `current` symlink points at the new
release, otherwise it rewrites a path that is about to change again.

### Configuration

| Key | Default | Description |
| --- | --- | --- |
| `key_bedrock_theme` | `''` | Theme folder name; required for `key:build:resources`. |
| `key_bedrock_theme_path` | `web/app/themes/<key_bedrock_theme>` | Theme path; override for a non-standard layout. |
| `key_build_command` | `yarn install --frozen-lockfile && yarn build` | Local build command. |
| `key_build_uploads` | `['assets/js/', 'style.css']` | Build artifacts to upload, relative to the theme path. Trailing slash = directory, no slash = single file. |
| `key_languages` | `['nl_NL']` | Languages installed by `key:install:languages`. |
| `key_wp_cli_version` / `key_wp_cli_sha512` | `3.0.1` and its checksum | wp-cli release to use. Change both together. |
| `key_wordfence_waf_file` | `wordfence_waf_file`, else `''` | Absolute path to Wordfence's WAF bootstrap file (e.g. `~/sites/example/shared/wordfence-waf.php`); required for `key:wordfence:fix-waf`. |

## Adding a platform

Create `recipe/key/<platform>.php` that requires the matching Deployer base
recipe and the shared `key` recipe:

```php
namespace Deployer;

require_once 'recipe/<platform>.php';

set('key_platform', '<PLATFORM>');

require_once __DIR__ . '/../key.php';
```

`key_platform` must be set before requiring `key.php`, so the task
descriptions pick up the `[<PLATFORM>]` prefix.

Platform-specific features live in per-feature files under
`recipe/key/<platform>/` (e.g. `recipe/key/october/sync.php`), required by the
wrapper. Sync features build on the shared helpers in `recipe/helpers/sync.php`:
define a `key_sync_<type>` option per sync type (a flat list of paths) and
register tasks that call `key_sync_prompt()` and `key_sync()`. Platforms with
a Vite build get the `key:build:resources` task by requiring the shared
`recipe/helpers/build.php`, as the Laravel and Statamic wrappers do.

## About Key Agency

[Key Agency](https://keyagency.nl) is a digital agency based in Amsterdam that
helps brands grow with strategy, content, technology and advertising working
together as one digital ecosystem. Our development team builds and maintains
websites and platforms (Laravel, Statamic, October CMS and WordPress) and uses
these recipes to deploy them.

## Contact

Questions, remarks or suggestions? Reach us at
[development@keyagency.nl](mailto:development@keyagency.nl).
