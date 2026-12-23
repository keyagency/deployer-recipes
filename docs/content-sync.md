# Syncing content

Statamic and October CMS have `key:sync:*` tasks that copy content between the
server and your machine with rsync. They never run during a deploy; call them
yourself:

```bash
vendor/bin/dep key:sync:content production   # Statamic
vendor/bin/dep key:sync:theme production     # October CMS
```

## Before a deploy

Forms, roles, addon settings and October theme content are deployed from git. If
clients edit them on production, a deploy replaces those edits unless they are
in git first:

1. Sync from the server to your machine.
2. Review and commit the changes.
3. Deploy.

Do this right before the deploy: edits made on the server after the sync are
replaced.

## What you are asked

- **Direction.** Remote → local is the default. Local → remote asks for an extra
  confirmation, because it overwrites files on the server.
- **Delete files that no longer exist on the source side?** The default is no.
  Answer yes when something was deleted on production, otherwise your local copy
  is committed and deployed again.
- **Extra types.** `key:sync:content` offers to include forms, addon settings and
  assets.

## Paths

Every type has a `key_sync_<type>` option with a list of paths. A trailing slash
is a directory; without a slash it is a single file. Only directories can mirror
deletions and get a backup. Add project-specific paths with `add()`:

```php
add('key_sync_content', ['resources/navigation/']);
```

Sources that do not exist and types without paths are skipped. Files are compared
by size and modification time. The SSH options of the host (port, identity file,
config file, arguments) are used.

## Backups

With `set('key_sync_backup', true)` the destination directory is copied before
each sync. Only the latest backup is kept.

| Destination | Backup |
| --- | --- |
| Local | `.sync-backup/<dir>` in the project, ignored by git |
| Server | `<deploy_path>/.dep/sync-backup/<dir>` |

## Configuration

<!-- AUTO-GENERATED: from recipe/helpers/sync.php -->

| Key | Default | Description |
| --- | --- | --- |
| `key_sync_<type>` | per platform | Paths per type, see [Statamic](platforms/statamic.md#configuration) and [October CMS](platforms/october.md#configuration). |
| `key_sync_excludes` | `[]` (October CMS: `['blocks.yaml']`) | Rsync exclude patterns for every sync. |
| `key_sync_backup` | `false` | Back up the destination directory before each sync. |

<!-- /AUTO-GENERATED -->
