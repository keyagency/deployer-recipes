<?php

namespace Keyagency\DeployerRecipes\Tests;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BuildTest extends RecipeTestCase
{
    private const THEME = 'web/app/themes/my-theme';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_CONFIG_NOSYSTEM' => '1'] as $name => $value) {
            putenv("$name=$value");
            $_SERVER[$name] = $_ENV[$name] = $value;
        }
        $this->shell("git init -q --bare -b main ../origin.git && git init -q -b main . && git remote add origin ../origin.git");
        $this->write('marker', 'first');
        $this->write(self::THEME . '/marker', 'first');
        $this->commit();
        $this->shell('git push -q origin main');
        $this->linkRelease('current', '1');
        $this->write($this->deployPath . '/shared/.env', "APP_KEY=key-secret\n");
    }

    public function testBuildsTheDeployedCommitInsteadOfTheLocalCheckout(): void
    {
        $this->loadLaravel();
        $this->deployRevision($this->shell('git rev-parse HEAD'));
        $this->write('marker', 'local, not deployed');
        $this->commit();

        $this->runTask('key:build:resources');

        $this->assertSame('first', $this->built('marker'));
    }

    public function testFetchesTheDeployedCommitWhenItIsMissingLocally(): void
    {
        $this->loadLaravel();
        $this->shell('git clone -q ../origin.git ../colleague');
        chdir('../colleague');
        $this->write('marker', 'from colleague');
        $this->commit();
        $this->shell('git push -q origin main');
        $revision = $this->shell('git rev-parse HEAD');
        chdir('../project');
        $this->deployRevision($revision);

        $this->runTask('key:build:resources');

        $this->assertSame('from colleague', $this->built('marker'));
    }

    public function testFailsClearlyWithoutRevision(): void
    {
        $this->loadLaravel();

        $this->expectExceptionMessage('REVISION');
        $this->runTask('key:build:resources');
    }

    public function testBuildOnlySeesAllowedEnvironmentVariables(): void
    {
        $this->loadLaravel();
        $this->deployRevision($this->shell('git rev-parse HEAD'));
        file_put_contents($this->deployPath . '/shared/.env', implode("\n", [
            'APP_KEY=key-secret',
            'APP_URL=https://example.test',
            'DB_PASSWORD=db-secret',
            'PUSHER_APP_KEY=public-key',
            'VITE_PUSHER_APP_KEY="${PUSHER_APP_KEY}"',
            'MAPS_KEY=maps',
        ]));
        \Deployer\add('key_build_env', ['MAPS_*']);

        $this->runTask('key:build:resources');

        $this->assertSame(implode("\n", [
            'APP_URL=https://example.test',
            'PUSHER_APP_KEY=public-key',
            'VITE_PUSHER_APP_KEY="${PUSHER_APP_KEY}"',
            'MAPS_KEY=maps',
        ]), trim($this->built('env')));
    }

    public function testInvalidEnvironmentPatternIsRejected(): void
    {
        $this->loadLaravel();
        $this->deployRevision($this->shell('git rev-parse HEAD'));
        \Deployer\set('key_build_env', ['VITE_.*|DB']);

        $this->expectExceptionMessage('key_build_env');
        $this->runTask('key:build:resources');
    }

    public function testWorktreeIsRemovedWhenTheBuildFails(): void
    {
        $this->loadLaravel();
        $this->deployRevision($this->shell('git rev-parse HEAD'));
        \Deployer\set('key_build_command', 'false');

        try {
            $this->runTask('key:build:resources');
            $this->fail('A failing build command must fail the task');
        } catch (\Deployer\Exception\RunException) {
        }

        $this->assertSame([], glob($this->workDir . '/tmp/*'));
        $this->assertCount(1, explode("\n", $this->shell('git worktree list')));
    }

    // Two projects may deploy a host with the same alias at the same time.
    public function testEveryBuildGetsItsOwnDirectory(): void
    {
        $this->loadLaravel();

        $this->assertNotSame(\Deployer\key_build_directory(), \Deployer\key_build_directory());
    }

    public function testBedrockIgnoresUncommittedThemeChanges(): void
    {
        $this->loadBedrock();
        $this->write(self::THEME . '/marker', 'uncommitted');

        $this->runTask('key:build:resources');

        $this->assertSame('first', file_get_contents($this->deployPath . '/releases/1/' . self::THEME . '/assets/js/marker'));
    }

    public function testBedrockUploadsToADeployPathWithTilde(): void
    {
        $this->loadBedrock();
        putenv('HOME=' . $this->workDir);
        $_SERVER['HOME'] = $_ENV['HOME'] = $this->workDir;
        \Deployer\currentHost()->set('deploy_path', '~/server');
        // The upload itself needs a real ssh target to expand ~, so only check the directories.
        \Deployer\set('key_build_uploads', []);
        \Deployer\key_bedrock_upload_directory(self::THEME, 'assets/js/');

        $this->assertDirectoryExists($this->deployPath . '/releases/1/' . self::THEME . '/assets/js');
        $this->assertDirectoryDoesNotExist('~');
    }

    private function loadLaravel(): void
    {
        $this->loadRecipe('key/laravel.php');
        \Deployer\set('key_build_tmp_path', $this->workDir . '/tmp');
        \Deployer\set('key_build_command', 'mkdir -p public/build && cp marker public/build/marker && cp .env public/build/env');
    }

    private function loadBedrock(): void
    {
        $this->loadRecipe('key/bedrock.php');
        $this->deployRevision($this->shell('git rev-parse HEAD'));
        \Deployer\set('key_build_tmp_path', $this->workDir . '/tmp');
        \Deployer\set('key_bedrock_theme', 'my-theme');
        \Deployer\set('key_build_uploads', ['assets/js/']);
        \Deployer\set('key_build_command', 'mkdir -p assets/js && cp marker assets/js/marker');
    }

    private function deployRevision(string $revision): void
    {
        file_put_contents($this->deployPath . '/releases/1/REVISION', "$revision\n");
    }

    private function built(string $file): string
    {
        return file_get_contents($this->deployPath . "/releases/1/public/build/$file");
    }

    private function commit(): void
    {
        $this->shell('git add -A && git -c user.name=test -c user.email=test@example.test commit -qm change');
    }

    private function shell(string $command): string
    {
        exec("$command 2>&1", $output, $code);
        $this->assertSame(0, $code, "$command: " . implode("\n", $output));
        return implode("\n", $output);
    }
}
