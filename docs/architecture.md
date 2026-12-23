# Architecture

A project loads one wrapper. The wrapper loads Deployer's recipe for that
platform, the shared recipe and the features the platform needs.

```text
deploy.php
└── recipe/key/<platform>.php        wrapper: label, shared dirs, deploy order
    ├── Deployer's own recipe        laravel, statamic or common
    ├── recipe/key.php               Slack, healthcheck, rollback
    ├── recipe/helpers/*.php         features used by several platforms
    └── recipe/key/<platform>/*.php  features of this platform
```

## Files

| File | Contents |
| --- | --- |
| `recipe/key.php` | Shared options, tasks and hooks; `key_env()` reads the local `.env` |
| `recipe/helpers/general.php` | `key_label()`, the `[PLATFORM]` prefix |
| `recipe/helpers/worktree.php` | Checks out the deployed commit in a temporary worktree |
| `recipe/helpers/build.php` | `key:build:resources` for Laravel and Statamic |
| `recipe/helpers/sync.php` | Questions, backup and rsync for the sync tasks |
| `recipe/key/laravel.php`, `statamic.php`, `october.php`, `bedrock.php` | The wrappers |
| `recipe/key/statamic/sync.php`, `recipe/key/october/sync.php` | Paths and sync tasks per platform |
| `recipe/key/bedrock/build.php`, `languages.php`, `wordfence.php` | The Bedrock tasks |

## Adding a platform

1. Create `recipe/key/<platform>.php`. Set `key_platform` before loading
   `key.php`, because the task descriptions use it:

   ```php
   namespace Deployer;

   require_once 'recipe/<platform>.php';

   set('key_platform', '<PLATFORM>');

   require_once __DIR__ . '/../key.php';
   ```

2. **Vite build to `public/build/`?** Also load `/../helpers/build.php`.
3. **Sync tasks?** Create `recipe/key/<platform>/sync.php` that loads
   `/../../helpers/sync.php`. Set a `key_sync_<type>` list per type and register
   tasks that call `key_sync_prompt()` and `key_sync()`. The
   [October CMS version](../recipe/key/october/sync.php) is a short example.
4. Add the wrapper to `tests/WrapperRecipeTest.php`.
5. Add `docs/platforms/<platform>.md` and link it from the
   [table of contents](README.md) and the [README](../README.md).
