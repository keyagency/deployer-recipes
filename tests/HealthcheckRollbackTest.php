<?php

namespace Keyagency\DeployerRecipes\Tests;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HealthcheckRollbackTest extends RecipeTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRecipe('key.php');
        mkdir($this->deployPath . '/releases/2');
        $this->write($this->deployPath . '/.dep/releases_log', '{"release_name":"1"}' . "\n" . '{"release_name":"2"}' . "\n");
        $this->linkRelease('current', '2');

        // Port 9 refuses the connection, so the check always fails.
        \Deployer\set('key_healthcheck_url', 'http://127.0.0.1:9/');
        \Deployer\set('key_healthcheck_retries', 1);
    }

    public function testFailedCheckDuringDeployRestoresThePreviousRelease(): void
    {
        $this->markDeployRun();

        $this->assertStringContainsString('rolled back', $this->failingHealthcheck());
        $this->assertSame('releases/1', readlink($this->deployPath . '/current'));
    }

    // Running the task by hand must never change what is live.
    public function testManualCheckNeverRollsBack(): void
    {
        $this->failingHealthcheck();

        $this->assertSame('releases/2', readlink($this->deployPath . '/current'));
    }

    public function testRollbackCanBeDisabled(): void
    {
        $this->markDeployRun();
        \Deployer\set('key_healthcheck_rollback', false);

        $this->failingHealthcheck();

        $this->assertSame('releases/2', readlink($this->deployPath . '/current'));
    }

    public function testFailingRollbackStillReportsTheHealthcheck(): void
    {
        $this->markDeployRun();
        \Deployer\set('rollback_candidate', '99');

        $message = $this->failingHealthcheck();

        $this->assertStringContainsString('Healthcheck failed', $message);
        $this->assertStringContainsString('still live', $message);
    }

    // deploy:release sets previous_release when an earlier release exists.
    private function markDeployRun(): void
    {
        \Deployer\set('previous_release', $this->deployPath . '/releases/1');
    }

    private function failingHealthcheck(): string
    {
        try {
            $this->runTask('key:healthcheck');
        } catch (\RuntimeException $exception) {
            return $exception->getMessage();
        }
        $this->fail('The healthcheck should have failed');
    }
}
