<?php

namespace Keyagency\DeployerRecipes\Tests;

use Deployer\Deployer;
use Deployer\Host\Localhost;
use Deployer\Task\Context;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Runs tasks against a Localhost host inside a temporary directory, so run(),
 * upload() and download() execute for real without a connection.
 */
abstract class RecipeTestCase extends TestCase
{
    protected Deployer $deployer;
    protected BufferedOutput $output;
    protected string $workDir;
    protected string $deployPath;
    private string $originalCwd;

    protected function setUp(): void
    {
        $this->originalCwd = getcwd();
        $this->workDir = realpath(sys_get_temp_dir()) . '/deployer-recipe-test-' . bin2hex(random_bytes(6));
        $this->deployPath = $this->workDir . '/server';
        mkdir($this->workDir . '/project', 0777, true);
        mkdir($this->deployPath . '/shared', 0777, true);
        mkdir($this->deployPath . '/releases/1', 0777, true);
        chdir($this->workDir . '/project');

        $this->output = new BufferedOutput();
        $this->deployer = new Deployer(new Application());
        $this->deployer['output'] = $this->output;
        $this->deployer['input'] = new ArrayInput([]);
    }

    /**
     * Load the recipe before pushing the host: with a context active, set()
     * writes to the host, and the recipe defaults would replace deploy_path.
     */
    protected function loadRecipe(string $file): void
    {
        require_once __DIR__ . '/../recipe/' . $file;
        $host = new Localhost('test');
        $host->set('deploy_path', $this->deployPath);
        Context::push(new Context($host));
    }

    protected function tearDown(): void
    {
        chdir($this->originalCwd);
        exec('rm -rf ' . escapeshellarg($this->workDir));
    }

    protected function runTask(string $name): void
    {
        $task = $this->deployer->tasks->get($name);
        (new \ReflectionProperty($task, 'callback'))->getValue($task)();
    }

    protected function write(string $path, string $contents): void
    {
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $contents);
    }

    // Point current (and optionally release) at a release, as deploy:symlink does.
    protected function linkRelease(string $name, string $release): void
    {
        $link = $this->deployPath . '/' . $name;
        if (is_link($link)) {
            unlink($link);
        }
        symlink("releases/$release", $link);
    }
}
