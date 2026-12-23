<?php

namespace Keyagency\DeployerRecipes\Tests;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class OctoberAssetVersionTest extends RecipeTestCase
{
    private const SHA = 'abcdef1234567890';
    private string $env;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRecipe('key/october.php');
        $this->env = $this->deployPath . '/shared/.env';
        $this->linkRelease('current', '1');
        $this->write($this->deployPath . '/releases/1/REVISION', self::SHA . "\n");
    }

    public function testLastVariableSurvivesMissingFinalNewline(): void
    {
        file_put_contents($this->env, "APP_KEY=abc\nDB_PASSWORD=secret");

        $this->runTask('key:asset:version');

        $this->assertSame("APP_KEY=abc\nDB_PASSWORD=secret\nASSET_VERSION=abcdef12\n", file_get_contents($this->env));
    }

    public function testExistingVersionIsReplaced(): void
    {
        file_put_contents($this->env, "ASSET_VERSION=old\nAPP_KEY=abc\n");

        $this->runTask('key:asset:version');

        $this->assertSame("APP_KEY=abc\nASSET_VERSION=abcdef12\n", file_get_contents($this->env));
    }

    public function testFilePermissionsAreKeptAndNoTemporaryFileIsLeft(): void
    {
        file_put_contents($this->env, "APP_KEY=abc\n");
        chmod($this->env, 0640);

        $this->runTask('key:asset:version');

        clearstatcache();
        $this->assertSame(0640, fileperms($this->env) & 0777);
        $this->assertSame(['.', '..', '.env'], scandir($this->deployPath . '/shared'));
    }

    public function testDeployPathWithTildeIsExpanded(): void
    {
        file_put_contents($this->env, "APP_KEY=abc\n");
        putenv('HOME=' . $this->workDir);
        $_SERVER['HOME'] = $_ENV['HOME'] = $this->workDir;
        \Deployer\currentHost()->set('deploy_path', '~/server');

        $this->runTask('key:asset:version');

        $this->assertStringContainsString("ASSET_VERSION=abcdef12\n", file_get_contents($this->env));
    }
}
