# Shared recipe

Every platform wrapper loads [`recipe/key.php`](../recipe/key.php). It adds
Slack messages, a healthcheck with automatic rollback, and an unlock after a
failed deploy.

## Tasks

| Task | Runs | Description |
| --- | --- | --- |
| `key:notify:start` | after `deploy:lock` | Slack: the deploy started |
| `key:healthcheck` | after `deploy:success` | Checks the HTTP status of `key_healthcheck_url` |
| `key:notify:success` | after `key:healthcheck` | Slack: the deploy succeeded |
| `key:notify:failure` | after `deploy:failed` | Slack: the deploy failed |
| `deploy:unlock` | after `key:notify:failure` | Deployer's own task, so a failed deploy never stays locked |

Slack comes before `deploy:unlock` on purpose: Deployer stops the
`deploy:failed` chain at the first task that fails, and `deploy:unlock` fails
whenever the host is unreachable.

## Slack

Add the webhook to your project's `.env`. No webhook means no notifications.

```dotenv
KEY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
```

The webhook is looked up in this order:

1. `set('key_slack_webhook', ...)` in `deploy.php`
2. the environment variable `KEY_SLACK_WEBHOOK`, for example in CI
3. `KEY_SLACK_WEBHOOK` in the local `.env`

A Slack problem shows a warning and never stops the deploy.

## Healthcheck

```php
set('key_healthcheck_url', 'https://example.com');
```

The deploy fails when the status does not match
`key_healthcheck_expected_status` after `key_healthcheck_retries` attempts. The
option takes one status or a list, for example `[200, 503]` for a staging site
in maintenance mode.

A failed check during a deploy also puts the previous release back live.
Database migrations are not reverted, so keep them compatible with the previous
release or set `key_healthcheck_rollback` to `false`. The first deploy to a
server has no previous release to go back to. Running `key:healthcheck` by hand
never rolls back.

## Configuration

<!-- AUTO-GENERATED: from recipe/key.php -->

| Key | Default | Description |
| --- | --- | --- |
| `key_platform` | set by the wrapper (`LARAVEL`, `STATAMIC`, `OCTOBER CMS`, `BEDROCK`) | Label in front of task descriptions and log output, e.g. `[STATAMIC] Syncing ...`. |
| `key_slack_webhook` | `KEY_SLACK_WEBHOOK` from the environment or `.env`, else `''` | Slack incoming-webhook URL. Empty = off. |
| `key_slack_title` | `application`, else `Project` | Title of the Slack message. |
| `key_slack_text` | ``Deploy of `{{target}}` to *{{alias}}* on `{{hostname}}` `` | Body of the Slack message. |
| `key_healthcheck_url` | `''` | URL to check. Empty = off. |
| `key_healthcheck_expected_status` | `200` | Accepted status, or a list of accepted statuses. |
| `key_healthcheck_retries` | `3` | Attempts before the healthcheck fails. |
| `key_healthcheck_pause` | `5` | Seconds between attempts. |
| `key_healthcheck_timeout` | `30` | Seconds before one attempt times out. |
| `key_healthcheck_rollback` | `true` | Put the previous release back live when the check fails during a deploy. |

<!-- /AUTO-GENERATED -->

The recipe also changes two Deployer defaults: `writable_mode` is `'skip'` and
`allow_anonymous_stats` is `false`. All options of this package start with
`key_`, so they do not collide with Deployer's own options.
