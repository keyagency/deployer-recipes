# October CMS

```php
require 'vendor/keyagency/deployer-recipes/recipe/key/october.php';
```

Loads Deployer's `laravel` recipe (October CMS is built on Laravel), the
[shared recipe](../shared-recipe.md) and the [sync tasks](../content-sync.md).

## What comes from git

Themes come from git, including `content/` and `meta/`. Clients edit those
through the backend, so sync them before you deploy, see
[Syncing content](../content-sync.md#before-a-deploy). `blocks.yaml` is excluded
from the sync and always comes from git.

## Deploy order

`deploy:prepare` → `system:update` → `deploy:vendors` → `october:migrate` →
`tailor:migrate` → `october:mirror` → `key:asset:version` →
`artisan:cache:clear` → `artisan:config:clear` → `artisan:view:clear` →
`deploy:publish`

## Tasks

| Task | Description |
| --- | --- |
| `system:update` | Writes `VERSION=<revision>` to `.version` in the release. |
| `october:migrate` | Runs `artisan october:migrate`. |
| `tailor:migrate` | Runs `artisan tailor:migrate`, which adds the columns for new blueprint fields. `october:migrate` does not do that, and saving an entry then fails with "Unknown column". Never drops columns; `tailor:prune` is not run. |
| `october:mirror` | Mirrors plugin and module assets into `public/`. |
| `key:asset:version` | Writes the first 8 characters of the deployed commit as `ASSET_VERSION` to the shared `.env`, for asset URLs with `?v=<sha>`. |
| `key:sync:theme` | Syncs `content/` and `meta/` of every theme in `key_october_themes`. |
| `key:sync:storage` | Syncs uploads and media. |

Every sync clears the cache on the receiving side.

## Configuration

<!-- AUTO-GENERATED: from recipe/key/october/sync.php -->

| Key | Default | Description |
| --- | --- | --- |
| `key_october_themes` | `['default']` | Themes for `key:sync:theme`. |
| `key_sync_theme` | `content/` and `meta/` of every theme in `key_october_themes` | Paths for `key:sync:theme`. Set the themes before calling `add('key_sync_theme', ...)`. |
| `key_sync_storage` | `['storage/app/uploads/', 'storage/app/media/']` | Paths for `key:sync:storage`. |
| `key_sync_excludes` | `['blocks.yaml']` | Files that no sync touches. |

<!-- /AUTO-GENERATED -->

To sync an extra theme, only change the theme list:

```php
set('key_october_themes', ['default', 'second-theme']);
```

See also [Shared recipe](../shared-recipe.md#configuration) and
[Syncing content](../content-sync.md#configuration).
