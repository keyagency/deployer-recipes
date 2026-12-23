<?php

namespace Keyagency\DeployerRecipes\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BedrockToolsTest extends RecipeTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRecipe('key/bedrock.php');
        $this->linkRelease('current', '1');
    }

    public function testWpCliIsInstalledOnceWhenTheChecksumMatches(): void
    {
        $this->serveWpCli('phar contents', hash('sha512', 'phar contents'));

        $path = \Deployer\key_wp_cli();
        unlink($this->workDir . '/download.phar');

        $this->assertSame($path, \Deployer\key_wp_cli());
        $this->assertSame('phar contents', file_get_contents(\Deployer\parse($path)));
    }

    public function testWpCliWithWrongChecksumIsRejected(): void
    {
        $this->serveWpCli('tampered', hash('sha512', 'phar contents'));

        try {
            \Deployer\key_wp_cli();
            $this->fail('A wrong checksum must be rejected');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('checksum', $exception->getMessage());
        }
        $this->assertSame([], glob($this->deployPath . '/.dep/wp-cli*'));
    }

    #[DataProvider('wafOptions')]
    public function testWafPathIsRewritten(string $option): void
    {
        $file = $this->waf("<?php\n\$path = '/srv/site/releases/12/web';\n");
        \Deployer\set($option, $file);

        $this->runTask('key:wordfence:fix-waf');

        $this->assertSame("<?php\n\$path = '/srv/site/current/web';\n", file_get_contents($file));
    }

    public static function wafOptions(): array
    {
        return [['key_wordfence_waf_file'], ['wordfence_waf_file']];
    }

    // PHP loads this file on every request, so a broken version must never be written.
    public function testInvalidWafFileIsLeftUntouched(): void
    {
        $broken = "<?php\n\$path = '/srv/site/releases/12/web'\nfoo(;\n";
        $file = $this->waf($broken);
        \Deployer\set('key_wordfence_waf_file', $file);

        try {
            $this->runTask('key:wordfence:fix-waf');
            $this->fail('An invalid WAF file must fail the task');
        } catch (\Deployer\Exception\RunException) {
        }

        $this->assertSame($broken, file_get_contents($file));
        $this->assertSame([$file], glob($file . '*'));
    }

    private function waf(string $contents): string
    {
        $file = $this->deployPath . '/shared/wordfence-waf.php';
        $this->write($file, $contents);
        return $file;
    }

    private function serveWpCli(string $contents, string $checksum): void
    {
        $this->write($this->workDir . '/download.phar', $contents);
        \Deployer\set('key_wp_cli_url', 'file://' . $this->workDir . '/download.phar');
        \Deployer\set('key_wp_cli_sha512', $checksum);
    }
}
