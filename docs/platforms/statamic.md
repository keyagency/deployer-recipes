# Statamic

```php
require 'vendor/keyagency/deployer-recipes/recipe/key/statamic.php';
```

Loads Deployer's `statamic` recipe, the [shared recipe](../shared-recipe.md), the
[frontend build](../frontend-build.md) and the [sync tasks](../content-sync.md).

## What comes from git

`content` and `public/assets` are shared between releases, so a deploy does not
change them on the server. Everything else comes from git, including forms, roles
and addon settings. Sync those before you deploy, see
[Syncing content](../content-sync.md#before-a-deploy).

## Deploy order

`deploy:prepare` → `deploy:vendors` → `key:build:resources` →
`artisan:storage:link` → `artisan:config:cache` → `artisan:cache:clear` →
`artisan:migrate` → `deploy:publish`

`statamic:stache:clear` runs right after `deploy:symlink`, before the
healthcheck. Deployer's `statamic:stache:warm` is left out because it is slow on
large sites; the Stache rebuilds on the next request. Disable the watcher in
production (`STATAMIC_STACHE_WATCHER=auto`).

## Tasks

| Task | Description |
| --- | --- |
| `key:build:resources` | Builds the frontend locally and uploads `public/build/`. |
| `key:sync:content` | Syncs content, and optionally forms, addon settings and assets. |
| `key:sync:forms` | Syncs forms and their blueprints. |
| `key:sync:addons` | Syncs addon settings. |
| `key:sync:assets` | Syncs assets. |

Every sync refreshes the Stache on the receiving side.

## Configuration

<!-- AUTO-GENERATED: from recipe/key/statamic/sync.php -->

| Key | Default | Description |
| --- | --- | --- |
| `key_sync_content` | `['content/', 'resources/users/', 'resources/sites.yaml', 'resources/preferences.yaml']` | Paths for `key:sync:content`. `resources/users/` holds roles and groups. |
| `key_sync_forms` | `['resources/forms/', 'resources/blueprints/forms/']` | Paths for `key:sync:forms`. |
| `key_sync_addons` | `['resources/addons/']` | Paths for `key:sync:addons`. |
| `key_sync_assets` | `['public/assets/']` | Paths for `key:sync:assets`. |

<!-- /AUTO-GENERATED -->

User accounts are not synced. If your project keeps them in files, add the path
with `add('key_sync_content', ['users/'])`. Those files contain password hashes,
so think twice before committing them.

See also [Shared recipe](../shared-recipe.md#configuration),
[Syncing content](../content-sync.md#configuration) and
[Building the frontend](../frontend-build.md#configuration).
