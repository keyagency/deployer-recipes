# Building the frontend

`key:build:resources` builds on your machine and uploads the result, so the
server needs no Node.

1. Read the deployed commit from the `REVISION` file on the server.
2. Check out that commit in a temporary git worktree. Local changes and the
   branch you have checked out do not matter.
3. Laravel and Statamic: write a `.env` with the build variables from the server.
4. Run `key_build_command`.
5. Upload the result and remove the worktree.

| Platform | Runs in | Uploads | Part of `deploy` |
| --- | --- | --- | --- |
| Laravel, Statamic | project root | `public/build/` | yes, after `deploy:vendors` |
| Bedrock | the theme directory | `key_build_uploads` | no, see [Bedrock](platforms/bedrock.md) |

October CMS has no build task.

## Variables from the server

Vite needs the `VITE_*` values of the server you deploy to. For Laravel and
Statamic only the variables in `key_build_env` are read from the remote `.env`,
plus the variables they refer to (`VITE_X="${X}"`). Other values, such as
database passwords, stay on the server.

Add what your build needs; `*` is a wildcard:

```php
add('key_build_env', ['MAPS_PUBLIC_KEY', 'SENTRY_*']);
```

## Build command

The default command needs Yarn 1 and an up-to-date `yarn.lock`. Override it for
npm, pnpm or a newer Yarn:

```php
set('key_build_command', 'npm ci && npm run build');
```

## Configuration

<!-- AUTO-GENERATED: from recipe/helpers/worktree.php and recipe/helpers/build.php -->

| Key | Default | Description |
| --- | --- | --- |
| `key_build_command` | `yarn install --frozen-lockfile && yarn build` | Local build command. |
| `key_build_tmp_path` | system temp dir | Directory in which each build gets its own worktree. |
| `key_build_env` | `['VITE_*', 'APP_NAME', 'APP_ENV', 'APP_URL', 'ASSET_URL']` | Laravel and Statamic: variables from the remote `.env` that the build can read. |

<!-- /AUTO-GENERATED -->

Bedrock has extra options for the theme, see
[Bedrock](platforms/bedrock.md#configuration).
