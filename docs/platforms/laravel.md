# Laravel

```php
require 'vendor/keyagency/deployer-recipes/recipe/key/laravel.php';
```

Loads Deployer's `laravel` recipe, the [shared recipe](../shared-recipe.md) and
the [frontend build](../frontend-build.md).

## Deploy order

Deployer's own Laravel deploy, with these tasks added:

| Task | When |
| --- | --- |
| `key:build:resources` | after `deploy:vendors` |
| `key:notify:*`, `key:healthcheck` | see [Shared recipe](../shared-recipe.md#tasks) |

Print the full order with `vendor/bin/dep tree deploy`.

## Tasks

| Task | Description |
| --- | --- |
| `key:build:resources` | Builds the frontend locally and uploads `public/build/`. |

No frontend build in your project? Disable the task in `deploy.php`:

```php
task('key:build:resources')->disable();
```

## Configuration

Laravel has no options of its own. See
[Shared recipe](../shared-recipe.md#configuration) and
[Building the frontend](../frontend-build.md#configuration).
