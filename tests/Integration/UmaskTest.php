<?php

namespace Eccube2\Tests\Integration;

/**
 * data/config/config.php の定数 UMASK を、CLI が umask に設定する (EC-CUBE/ec-cube2#1473 と同じ定数)。
 *
 * EC-CUBE は初期化で umask(0) にするので、UMASK が無いと CLI が作るファイルは 0666 / 0777 になる。
 * Web サーバーの書き込み権限を絞った環境では restrict-permissions.sh が UMASK を設定しているので、ここでは確かめない。
 */
class UmaskTest extends IntegrationTestCase
{
    /** @var string|null */
    private $config;

    protected function setUp(): void
    {
        parent::setUp();

        if (self::isRestrictedPermissions()) {
            $this->markTestSkipped('restrict-permissions.sh が UMASK を設定している');
        }

        $file = self::configFile();
        $this->config = (string) file_get_contents($file);
        $this->assertStringNotContainsString("'UMASK'", $this->config, 'config.php に UMASK が既にあります');
        // 先頭の <?php の次の行に入れる
        file_put_contents($file, preg_replace('/^<\?php\R/', "<?php\ndefine('UMASK', 0022);\n", $this->config, 1));
    }

    protected function tearDown(): void
    {
        if ($this->config !== null) {
            file_put_contents(self::configFile(), $this->config);
        }

        parent::tearDown();
    }

    private static function configFile(): string
    {
        return self::$eccubeRoot . '/data/config/config.php';
    }

    public function testBackupFilesAreNotWorldWritable()
    {
        $name = 'clitest_umask_' . date('YmdHis');
        $result = $this->eccube(['backup:create', $name, 'UMASK のテスト']);
        $this->assertCommandSucceeded($result);

        $created = [];
        $writable = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::$eccubeRoot . '/data/downloads/backup', \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $file) {
            /** @var \SplFileInfo $file */
            if (strpos($file->getPathname(), $name) === false) {
                continue;
            }
            $created[] = $file->getPathname();
            if (($file->getPerms() & 0022) !== 0) {
                $writable[] = sprintf('%s (%o)', substr($file->getPathname(), strlen(self::$eccubeRoot) + 1), $file->getPerms() & 0777);
            }
        }

        $this->eccube(['backup:delete', $name, '--yes']);

        $this->assertNotEmpty($created, 'バックアップのファイルができていません' . "\n" . $result->describe());
        $this->assertSame([], $writable, 'UMASK (0022) が効いていません');
    }
}
