# Runbook

Deploying with these recipes, going back, fixing common problems and releasing
the package itself.

## Commands

Run these in your project. Use `vendor/bin/dep`, not a global `dep`: Deployer 7
cannot load these recipes.

| Command | Description |
| --- | --- |
| `vendor/bin/dep deploy production` | Deploy |
| `vendor/bin/dep tree deploy` | Print the order of the deploy tasks |
| `vendor/bin/dep key:healthcheck production` | Check the live site; never rolls back |
| `vendor/bin/dep releases production` | List the releases on the server |
| `vendor/bin/dep rollback production` | Put the previous release back live |
| `vendor/bin/dep deploy:unlock production` | Remove the deploy lock |
| `vendor/bin/dep list` | List all tasks |

## Deploying

1. Statamic and October CMS: [sync the content](content-sync.md#before-a-deploy)
   and commit it.
2. Commit and push. Deployer deploys what is on the git remote, not your local
   files.
3. Deploy to staging and check the site.
4. Deploy to production.

## Rolling back

- **Failed healthcheck:** the previous release is put back automatically, see
  [Shared recipe](shared-recipe.md#healthcheck).
- **By hand:** `vendor/bin/dep rollback production`.

Both only switch the code. Database migrations, the shared `.env` and other
shared files stay as they are.

## Monitoring

`key:healthcheck` runs at the end of each deploy when `key_healthcheck_url` is
set. With a Slack webhook, every start, success and failure is reported. There is
no monitoring between deploys.

## Common problems

| What you see | Cause and fix |
| --- | --- |
| `Deploy locked by ...` | Another deploy is running, or one was interrupted. Check with your team, then run `deploy:unlock`. |
| The build stops on `yarn install --frozen-lockfile` | `yarn.lock` does not match `package.json`. Run `yarn install` and commit the lockfile. For npm or pnpm, set [`key_build_command`](frontend-build.md#build-command). |
| A value is missing in the built JavaScript | The variable is not in the server's `.env`, or not in [`key_build_env`](frontend-build.md#variables-from-the-server). |
| `Cannot build: no valid REVISION file in the release` | `key:build:resources` ran before there was a release. Deploy first. |
| `Healthcheck failed for ...` | The message shows the expected status, the received status and whether the site was rolled back. Status `0` means there was no response. |
| `Slack notification not sent: ...` | Only a warning; the deploy continues. Check `KEY_SLACK_WEBHOOK`. |
| A client's change to a form or theme is gone | It was not in git when you deployed. Copy it from the previous release in `<deploy_path>/releases/`. |
| A form that was deleted on production is back | The sync kept your local copy. Answer yes to the delete question, see [Syncing content](content-sync.md#what-you-are-asked). |
| `The wp-cli download does not match the checksum` | `key_wp_cli_version` and `key_wp_cli_sha512` do not belong together. |

## Releasing this package

1. In `CHANGELOG.md`, add a section `## [x.y.z] - YYYY-MM-DD`. The release
   workflow uses it as release notes and fails without it.
2. Commit as `Release x.y.z`.
3. Tag and push:

   ```bash
   git tag -a vx.y.z -m "Release x.y.z"
   git push --atomic origin main vx.y.z
   ```

The [release workflow](../.github/workflows/release.yml) runs all checks and then
creates the GitHub release.
