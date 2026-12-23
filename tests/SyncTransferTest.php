<?php

namespace Keyagency\DeployerRecipes\Tests;

use Deployer\Host\Host;
use Deployer\Task\Context;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SyncTransferTest extends RecipeTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRecipe('helpers/sync.php');
        $this->linkRelease('current', '1');
    }

    protected function loadRecipe(string $file): void
    {
        require_once 'recipe/common.php';
        parent::loadRecipe($file);
    }

    // content/ is a symlink to shared/ on the server, so the backup must hold real files.
    public function testRemoteBackupOfSharedDirSurvivesAnOverwrite(): void
    {
        $this->write($this->deployPath . '/shared/content/page.md', 'original');
        symlink('../../shared/content', $this->deployPath . '/releases/1/content');

        \Deployer\key_sync_backup_destination('content/', false);
        file_put_contents($this->deployPath . '/shared/content/page.md', 'overwritten');

        $this->assertSame('original', file_get_contents($this->deployPath . '/.dep/sync-backup/content/page.md'));
    }

    public function testRemoteBackupReplacesThePreviousOne(): void
    {
        $this->write($this->deployPath . '/.dep/sync-backup/content/stale.md', 'old');
        $this->write($this->deployPath . '/releases/1/content/page.md', 'v2');

        \Deployer\key_sync_backup_destination('content/', false);

        $this->assertSame(['.', '..', 'page.md'], scandir($this->deployPath . '/.dep/sync-backup/content'));
    }

    public function testPullCopiesFilesAndHonoursExcludes(): void
    {
        $this->write($this->deployPath . '/releases/1/content/page.md', 'remote');
        $this->write($this->deployPath . '/releases/1/content/blocks.yaml', 'remote');
        \Deployer\set('key_sync_excludes', ['blocks.yaml']);

        \Deployer\key_rsync('content', 'content/', true, false);

        $this->assertSame('remote', file_get_contents('content/page.md'));
        $this->assertFileDoesNotExist('content/blocks.yaml');
    }

    public function testDeleteOnlyRemovesFilesWhenRequested(): void
    {
        $this->write($this->deployPath . '/releases/1/content/page.md', 'remote');
        $this->write('content/local.md', 'local only');

        \Deployer\key_rsync('content', 'content/', true, false);
        $this->assertFileExists('content/local.md');

        \Deployer\key_rsync('content', 'content/', true, true);
        $this->assertFileDoesNotExist('content/local.md');
    }

    // Pressing Enter on every question must never delete local work.
    public function testDefaultAnswersPullWithoutDeleting(): void
    {
        $this->deployer['input']->setInteractive(false);

        $this->assertSame([true, false], \Deployer\key_sync_prompt('content'));
    }

    public function testSshOptionsOfTheHostAreUsed(): void
    {
        $this->write('content/page.md', 'local');
        $this->write($this->workDir . '/bin/rsync', "#!/bin/sh\nprintf '%s\\n' \"\$@\" > '$this->workDir/args'\n");
        chmod($this->workDir . '/bin/rsync', 0755);
        $path = $this->workDir . '/bin:' . getenv('PATH');
        putenv("PATH=$path");
        $_SERVER['PATH'] = $_ENV['PATH'] = $path;

        $host = new Host('example.test');
        $host->set('deploy_path', '/srv/site')->set('identity_file', '/keys/deploy')->set('port', 2222);
        Context::push(new Context($host));

        \Deployer\key_rsync('content', 'content/', false, false);

        $args = file_get_contents($this->workDir . '/args');
        $this->assertStringContainsString('/keys/deploy', $args);
        $this->assertStringContainsString('2222', $args);
        $this->assertStringContainsString('example.test:/srv/site/current/content/', $args);
    }
}
