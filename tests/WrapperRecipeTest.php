<?php

namespace Keyagency\DeployerRecipes\Tests;

use Deployer\Deployer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WrapperRecipeTest extends TestCase
{
    #[DataProvider('wrappers')]
    public function testWrapperRegistersBaseAndKeyTasks(string $file, array $extraTasks): void
    {
        $deployer = new Deployer(new Application());
        require __DIR__ . '/../recipe/key/' . $file;

        $this->assertTrue($deployer->tasks->has('deploy'), "base 'deploy' missing in $file");
        $this->assertTrue($deployer->tasks->has('key:notify:start'), "key tasks missing in $file");
        foreach ($extraTasks as $task) {
            $this->assertTrue($deployer->tasks->has($task), "task '$task' missing in $file");
        }

        $this->assertContains('key:notify:start', $deployer->tasks->get('deploy:lock')->getAfter(), "start hook missing in $file");
        $this->assertContains('key:healthcheck', $deployer->tasks->get('deploy:success')->getAfter(), "healthcheck hook missing in $file");
    }

    public function testOctoberDeployRunsTailorMigrateAfterOctoberMigrate(): void
    {
        $deployer = new Deployer(new Application());
        require __DIR__ . '/../recipe/key/october.php';

        $deploy = $deployer->tasks->get('deploy');
        $this->assertInstanceOf(\Deployer\Task\GroupTask::class, $deploy);
        $group = $deploy->getGroup();
        $index = array_search('october:migrate', $group, true);
        $this->assertNotFalse($index, 'october:migrate missing from deploy');
        $this->assertSame('tailor:migrate', $group[$index + 1] ?? null, 'tailor:migrate must follow october:migrate');
    }

    // Checking or reporting success before the Stache is cleared would test stale content.
    public function testStatamicClearsTheStacheBeforeTheHealthcheck(): void
    {
        $deployer = new Deployer(new Application());
        require __DIR__ . '/../recipe/key/statamic.php';

        $names = array_map(fn ($task) => $task->getName(), $deployer->scriptManager->getTasks('deploy'));
        $order = array_values(array_intersect($names, ['deploy:symlink', 'statamic:stache:clear', 'key:healthcheck', 'key:notify:success']));

        $this->assertSame(['deploy:symlink', 'statamic:stache:clear', 'key:healthcheck', 'key:notify:success'], $order);
    }

    public static function wrappers(): array
    {
        return [
            'laravel' => ['laravel.php', []],
            'statamic' => ['statamic.php', [
                'key:build:resources',
                'key:sync:content',
                'key:sync:assets',
                'key:sync:forms',
                'key:sync:addons',
            ]],
            'october' => ['october.php', [
                'tailor:migrate',
                'key:sync:theme',
                'key:sync:storage',
                'key:asset:version',
            ]],
            'bedrock' => ['bedrock.php', [
                'key:build:resources',
                'key:install:languages',
            ]],
        ];
    }
}
