# Contributing

## Setup

You need PHP 8.3 or higher, Composer, git and rsync.

```bash
git clone git@github.com:keyagency/deployer-recipes.git
cd deployer-recipes
composer install
```

## Checks

<!-- AUTO-GENERATED: from composer.json and .github/workflows/tests.yml -->

| Command | Description |
| --- | --- |
| `composer test` | PHPUnit |
| `composer analyse` | PHPStan, level 5 |
| `composer audit` | Known vulnerabilities in dependencies |

<!-- /AUTO-GENERATED -->

GitHub runs all three on every push to `main` and on pull requests. PHPUnit runs
on PHP 8.3, 8.4 and 8.5. One test file: `vendor/bin/phpunit tests/BuildTest.php`.

## Tests

Write the test first and see it fail. Most tests extend
[`RecipeTestCase`](../tests/RecipeTestCase.php). It gives every test a temporary
"server" on your own machine, so tasks really run, without a connection:

```php
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ExampleTest extends RecipeTestCase
{
    public function testWritesTheVersion(): void
    {
        $this->loadRecipe('key/october.php');
        $this->linkRelease('current', '1');
        $this->write($this->deployPath . '/releases/1/REVISION', str_repeat('a', 40));

        $this->runTask('key:asset:version');

        $this->assertStringContainsString('ASSET_VERSION=aaaaaaaa', file_get_contents($this->deployPath . '/shared/.env'));
    }
}
```

Separate processes are needed because recipes register global functions.
`runTask()` runs only the task itself, not its hooks.

To try a change in a real project, point Composer at your local copy with a
[path repository](https://getcomposer.org/doc/05-repositories.md#path) and deploy
to staging.

## Conventions

- Options, tasks and functions start with `key_` or `key:`.
- Defaults that depend on another option are closures, so they see what the
  project sets later.
- Hooks are always registered. Whether a task does something is decided while it
  runs, because the project configures its options after loading the recipe.
- Quote paths in shell commands with `quote()`, but not the deploy path itself:
  it may start with `~`.
- Comments are in English and only where the code needs explaining. Use `/** */`
  for more than one line.
- Do not align variables or array values with extra spaces.

## Before you push

- [ ] `composer test` and `composer analyse` pass
- [ ] New behaviour has a test
- [ ] The docs describe the new behaviour, including the tables with defaults
- [ ] `CHANGELOG.md` states what changed, as plain facts
- [ ] No secrets, client names or server names: this repository is public
