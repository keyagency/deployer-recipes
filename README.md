# keyagency/deployer-recipes

Key Agency's shared [Deployer 8](https://deployer.org) recipes for Laravel,
Statamic, October CMS and WordPress (Bedrock):

- Slack messages when a deploy starts, succeeds or fails
- a healthcheck after each deploy, with automatic rollback
- local frontend builds, uploaded to the server
- tasks to sync content between the server and your machine

## Install

You need PHP 8.3 or higher.

```bash
composer require --dev keyagency/deployer-recipes
```

## Quick start

Load the wrapper for your platform in your project's `deploy.php`:

```php
<?php

namespace Deployer;

require 'vendor/keyagency/deployer-recipes/recipe/key/<platform>.php';

set('application', 'Example');
set('repository', 'git@github.com:example/example.git');
set('key_healthcheck_url', 'https://example.com');

host('production')
    ->set('hostname', 'example.com')
    ->set('remote_user', 'deploy')
    ->set('deploy_path', '/var/www/example')
    ->set('branch', 'main');
```

Want Slack messages? Add the webhook to your project's `.env`:

```dotenv
KEY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
```

Deploy with the Deployer version that this package installs. A global `dep` 7
cannot load these recipes.

```bash
vendor/bin/dep deploy production
```

## Platforms

| Platform | `<platform>` | Documentation |
| --- | --- | --- |
| Laravel | `laravel` | [docs/platforms/laravel.md](docs/platforms/laravel.md) |
| Statamic | `statamic` | [docs/platforms/statamic.md](docs/platforms/statamic.md) |
| October CMS | `october` | [docs/platforms/october.md](docs/platforms/october.md) |
| WordPress (Bedrock) | `bedrock` | [docs/platforms/bedrock.md](docs/platforms/bedrock.md) |

Is your platform not listed? See
[Adding a platform](docs/architecture.md#adding-a-platform).

## Documentation

| I want to ... | Go to |
| --- | --- |
| Set up Slack, the healthcheck or the rollback | [docs/shared-recipe.md](docs/shared-recipe.md) |
| Copy content from production to my machine | [docs/content-sync.md](docs/content-sync.md) |
| Change how the frontend is built | [docs/frontend-build.md](docs/frontend-build.md) |
| Deploy, roll back or solve a problem | [docs/RUNBOOK.md](docs/RUNBOOK.md) |
| Work on this package | [docs/CONTRIBUTING.md](docs/CONTRIBUTING.md) |
| See what changed | [CHANGELOG.md](CHANGELOG.md) |

All pages: [docs/README.md](docs/README.md).

## About Key Agency

[Key Agency](https://keyagency.nl) is a digital agency based in Amsterdam that
helps brands grow with strategy, content, technology and advertising working
together as one digital ecosystem. Our development team builds and maintains
websites and platforms (Laravel, Statamic, October CMS and WordPress) and uses
these recipes to deploy them.

## Contact

Questions, remarks or suggestions? Reach us at
[development@keyagency.nl](mailto:development@keyagency.nl).
