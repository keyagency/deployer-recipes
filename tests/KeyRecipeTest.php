<?php
namespace Keyagency\DeployerRecipes\Tests;

use Deployer\Configuration;
use Deployer\Deployer;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;

/**
 * Each test method runs in its own PHP process so the recipe file (and any
 * functions it defines) loads exactly once per method — no "cannot redeclare"
 * fatals and no cross-method singleton contamination.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class KeyRecipeTest extends TestCase
{
    private Deployer $deployer;
    private string $originalCwd;
    private string $workDir;

    protected function setUp(): void
    {
        $this->deployer = new Deployer(new Application());
        require_once __DIR__ . '/../recipe/key.php';

        /**
         * key_env() falls back to the .env in getcwd(), so run each test in
         * its own temporary directory to control whether a .env exists.
         */
        $this->originalCwd = getcwd();
        $this->workDir = sys_get_temp_dir() . '/deployer-key-test-' . uniqid();
        mkdir($this->workDir, 0777, true);
        chdir($this->workDir);
    }

    protected function tearDown(): void
    {
        putenv('KEY_SLACK_WEBHOOK');
        chdir($this->originalCwd);
        exec('rm -rf ' . escapeshellarg($this->workDir));
    }

    /**
     * Returns the raw (unresolved) value stored in Configuration without
     * triggering placeholder expansion.
     */
    private function getRawConfig(string $key): mixed
    {
        $ref = new \ReflectionClass(Configuration::class);
        $method = $ref->getMethod('fetch');
        return $method->invoke($this->deployer->config, $key);
    }

    public function testConfigDefaults(): void
    {
        // The webhook default is a lazy closure; without env or .env it resolves to ''.
        $this->assertInstanceOf(\Closure::class, $this->getRawConfig('key_slack_webhook'));
        $this->assertSame('', \Deployer\get('key_slack_webhook'));
        $this->assertSame('Project', \Deployer\get('key_slack_title'));
        $this->assertSame(30, $this->getRawConfig('key_healthcheck_timeout'));
        $this->assertTrue($this->getRawConfig('key_healthcheck_rollback'));
        $this->assertSame('Deploy of `{{target}}` to *{{alias}}* on `{{hostname}}`', $this->getRawConfig('key_slack_text'));
        $this->assertSame('', $this->getRawConfig('key_healthcheck_url'));
        $this->assertSame(200, $this->getRawConfig('key_healthcheck_expected_status'));
        $this->assertSame(3, $this->getRawConfig('key_healthcheck_retries'));
        $this->assertSame(5, $this->getRawConfig('key_healthcheck_pause'));
    }

    public function testWebhookIsReadFromProjectDotEnv(): void
    {
        file_put_contents($this->workDir . '/.env', "APP_NAME=test\nKEY_SLACK_WEBHOOK=https://hooks.slack.com/services/abc\n");

        $this->assertSame('https://hooks.slack.com/services/abc', \Deployer\get('key_slack_webhook'));
    }

    public function testWebhookDotEnvQuotesAreStripped(): void
    {
        file_put_contents($this->workDir . '/.env', "KEY_SLACK_WEBHOOK=\"https://hooks.slack.com/services/abc\"\n");

        $this->assertSame('https://hooks.slack.com/services/abc', \Deployer\get('key_slack_webhook'));
    }

    public function testWebhookDotEnvLastAssignmentWins(): void
    {
        file_put_contents($this->workDir . '/.env', "KEY_SLACK_WEBHOOK=https://hooks.slack.com/first\nKEY_SLACK_WEBHOOK=https://hooks.slack.com/last\n");

        $this->assertSame('https://hooks.slack.com/last', \Deployer\get('key_slack_webhook'));
    }

    public function testWebhookDotEnvInlineCommentIsStripped(): void
    {
        file_put_contents($this->workDir . '/.env', "KEY_SLACK_WEBHOOK=https://hooks.slack.com/services/abc # production webhook\n");

        $this->assertSame('https://hooks.slack.com/services/abc', \Deployer\get('key_slack_webhook'));
    }

    public function testRealEnvironmentVariableWinsOverDotEnv(): void
    {
        file_put_contents($this->workDir . '/.env', "KEY_SLACK_WEBHOOK=https://hooks.slack.com/from-file\n");
        putenv('KEY_SLACK_WEBHOOK=https://hooks.slack.com/from-env');

        $this->assertSame('https://hooks.slack.com/from-env', \Deployer\get('key_slack_webhook'));
    }

    public function testExplicitSetWinsOverDotEnv(): void
    {
        file_put_contents($this->workDir . '/.env', "KEY_SLACK_WEBHOOK=https://hooks.slack.com/from-file\n");
        \Deployer\set('key_slack_webhook', 'https://hooks.slack.com/from-set');

        $this->assertSame('https://hooks.slack.com/from-set', \Deployer\get('key_slack_webhook'));
    }

    public function testNotifyTasksRegistered(): void
    {
        $this->assertTrue($this->deployer->tasks->has('key:notify:start'));
        $this->assertTrue($this->deployer->tasks->has('key:notify:success'));
        $this->assertTrue($this->deployer->tasks->has('key:notify:failure'));
    }

    /**
     * Httpie::send() throws for an empty URL, so a missing no-op guard would
     * make this call throw. No throw means the guard works.
     */
    public function testSlackNotifyIsNoOpWhenWebhookIsEmpty(): void
    {
        $this->expectNotToPerformAssertions();
        \Deployer\key_slack_notify('#cccccc', 'started');
    }

    /**
     * Neither a transport error, a rejected webhook nor an unknown placeholder
     * may abort the deploy, but each must be visible in the output.
     */
    public function testSlackProblemsWarnWithoutThrowing(): void
    {
        $output = $this->pushHost();
        \Deployer\set('target', 'production');
        \Deployer\set('key_slack_webhook', 'http://127.0.0.1:9/hook-secret');

        \Deployer\key_slack_notify('#cccccc', 'started');
        \Deployer\set('key_slack_text', '{{does_not_exist}}');
        \Deployer\key_slack_notify('#cccccc', 'started');

        $log = $output->fetch();
        $this->assertSame(2, substr_count($log, 'Slack notification not sent'));
        $this->assertStringNotContainsString('hook-secret', $log);
    }

    public function testRejectedSlackWebhookWarns(): void
    {
        $output = $this->pushHost();
        [$process, $port] = $this->startWebServer(404);

        try {
            \Deployer\set('target', 'production');
            \Deployer\set('key_slack_webhook', "http://127.0.0.1:$port/");
            \Deployer\key_slack_notify('#cccccc', 'started');
            $this->assertStringContainsString('HTTP 404', $output->fetch());
        } finally {
            $this->stopWebServer($process);
        }
    }

    private function pushHost(): \Symfony\Component\Console\Output\BufferedOutput
    {
        $output = new \Symfony\Component\Console\Output\BufferedOutput();
        $this->deployer['output'] = $output;
        \Deployer\Task\Context::push(new \Deployer\Task\Context(new \Deployer\Host\Localhost('test')));
        return $output;
    }

    public function testHealthcheckTaskRegistered(): void
    {
        $this->assertTrue($this->deployer->tasks->has('key:healthcheck'));
    }

    public function testHealthcheckIsNoOpWhenUrlIsEmpty(): void
    {
        $this->expectNotToPerformAssertions();
        $task = $this->deployer->tasks->get('key:healthcheck');
        // Task::$callback is private with no public getter; use reflection to invoke it.
        $ref = new \ReflectionProperty($task, 'callback');
        $callback = $ref->getValue($task);
        $callback();
    }

    /**
     * The healthcheck must try key_healthcheck_retries times and then fail
     * with a message naming the attempt count. Port 9 (discard) refuses the
     * connection, so every attempt yields status 0 instead of the expected 200.
     */
    public function testHealthcheckRetriesBeforeFailing(): void
    {
        /**
         * fetch() and warning() need an output and a host context; the
         * container defaults throw.
         */
        $this->deployer['output'] = new \Symfony\Component\Console\Output\NullOutput();
        \Deployer\Task\Context::push(new \Deployer\Task\Context(new \Deployer\Host\Host('test')));

        \Deployer\set('key_healthcheck_url', 'http://127.0.0.1:9/health');
        \Deployer\set('key_healthcheck_retries', 2);
        \Deployer\set('key_healthcheck_pause', 0);

        $task = $this->deployer->tasks->get('key:healthcheck');
        $ref = new \ReflectionProperty($task, 'callback');
        $callback = $ref->getValue($task);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('after 2 attempt(s)');
        $callback();
    }

    public function testExpectedStatusAcceptsScalarsAndArrays(): void
    {
        \Deployer\set('key_healthcheck_expected_status', 200);
        $this->assertSame([200], \Deployer\key_healthcheck_expected_statuses());

        \Deployer\set('key_healthcheck_expected_status', '200');
        $this->assertSame([200], \Deployer\key_healthcheck_expected_statuses());

        \Deployer\set('key_healthcheck_expected_status', [200, 503]);
        $this->assertSame([200, 503], \Deployer\key_healthcheck_expected_statuses());
    }

    // A misconfigured value must not make the healthcheck accept every response.
    public function testExpectedStatusFallsBackToTwoHundred(): void
    {
        \Deployer\set('key_healthcheck_expected_status', '');
        $this->assertSame([200], \Deployer\key_healthcheck_expected_statuses());

        \Deployer\set('key_healthcheck_expected_status', []);
        $this->assertSame([200], \Deployer\key_healthcheck_expected_statuses());
    }

    // A staging site answering 503 in maintenance mode must not fail the deploy.
    public function testHealthcheckAcceptsAnyExpectedStatus(): void
    {
        $output = $this->pushHost();

        [$process, $port] = $this->startWebServer(503);

        try {
            \Deployer\set('key_healthcheck_url', "http://127.0.0.1:$port/");
            \Deployer\set('key_healthcheck_expected_status', [200, 503]);
            \Deployer\set('key_healthcheck_retries', 1);
            \Deployer\set('key_healthcheck_pause', 0);

            $task = $this->deployer->tasks->get('key:healthcheck');
            $ref = new \ReflectionProperty($task, 'callback');
            $callback = $ref->getValue($task);

            $callback();
            $this->assertStringContainsString('got 503', $output->fetch());
        } finally {
            $this->stopWebServer($process);
        }
    }

    public function testHealthcheckFailsWhenStatusIsNotExpected(): void
    {
        $this->deployer['output'] = new \Symfony\Component\Console\Output\NullOutput();
        \Deployer\Task\Context::push(new \Deployer\Task\Context(new \Deployer\Host\Host('test')));

        [$process, $port] = $this->startWebServer(500);

        try {
            \Deployer\set('key_healthcheck_url', "http://127.0.0.1:$port/");
            \Deployer\set('key_healthcheck_expected_status', [200, 503]);
            \Deployer\set('key_healthcheck_retries', 1);
            \Deployer\set('key_healthcheck_pause', 0);

            $task = $this->deployer->tasks->get('key:healthcheck');
            $ref = new \ReflectionProperty($task, 'callback');
            $callback = $ref->getValue($task);

            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('expected one of 200, 503, got 500');
            $callback();
        } finally {
            $this->stopWebServer($process);
        }
    }

    /**
     * Boots PHP's built-in web server on a free port, answering every request
     * with the given status. Returns the process handle and the port.
     */
    private function startWebServer(int $status): array
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $this->assertNotFalse($probe, "Could not reserve a port: $errstr");
        $port = (int) explode(':', stream_socket_get_name($probe, false))[1];
        fclose($probe);

        $router = $this->workDir . '/router.php';
        file_put_contents($router, "<?php http_response_code($status);\n");

        $descriptors = [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']];
        $process = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $this->workDir, $router],
            $descriptors,
            $pipes
        );
        $this->assertIsResource($process, 'Could not start the built-in web server');
        fclose($pipes[0]);

        // The server needs a moment before it accepts connections.
        for ($i = 0; $i < 100; $i++) {
            $connection = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($connection !== false) {
                fclose($connection);
                return [$process, $port];
            }
            usleep(50000);
        }

        $this->fail("Built-in web server did not come up on port $port");
    }

    private function stopWebServer($process): void
    {
        proc_terminate($process);
        proc_close($process);
    }

    /**
     * Verifies that the hooks wired in recipe/key.php are registered on the
     * correct Deployer tasks.
     */
    public function testDeployHooksWired(): void
    {
        $lockTask = $this->deployer->tasks->get('deploy:lock');
        $successTask = $this->deployer->tasks->get('deploy:success');
        $failedTask = $this->deployer->tasks->get('deploy:failed');

        $this->assertContains('key:notify:start', $lockTask->getAfter(), 'a deploy refused by the lock must not report that it started');

        $failedAfter = $failedTask->getAfter();
        $notifyFailureIdx = array_search('key:notify:failure', $failedAfter, true);
        $unlockIdx = array_search('deploy:unlock', $failedAfter, true);
        $this->assertNotFalse($notifyFailureIdx, 'deploy:failed task should run key:notify:failure after it');
        $this->assertNotFalse($unlockIdx, 'deploy:failed task should run deploy:unlock after it');
        $this->assertLessThan($unlockIdx, $notifyFailureIdx, 'key:notify:failure must run before deploy:unlock: Deployer aborts the remaining deploy:failed chain on the first failing task, and deploy:unlock fails whenever the host is unreachable');

        $successAfter = $successTask->getAfter();
        $healthcheckIdx = array_search('key:healthcheck', $successAfter, true);
        $notifySuccessIdx = array_search('key:notify:success', $successAfter, true);
        $this->assertNotFalse($healthcheckIdx, 'deploy:success task should run key:healthcheck after it');
        $this->assertNotFalse($notifySuccessIdx, 'deploy:success task should run key:notify:success after it');
        $this->assertLessThan($notifySuccessIdx, $healthcheckIdx, 'key:healthcheck must run before key:notify:success so success is only reported when healthy');
    }
}
