<?php

use PHPUnit\Framework\TestCase;

class CleanerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/moviezila_cleaner_' . uniqid() . '/';
        mkdir($this->dir, 0755, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '*') as $file) {
            is_dir($file) ? rmdir($file) : unlink($file);
        }
        rmdir($this->dir);
    }

    private function makeFile(string $name, int $ageSeconds): string
    {
        $path = $this->dir . $name;
        file_put_contents($path, '{}');
        touch($path, time() - $ageSeconds);
        return $path;
    }

    public function testEmptyDirectoryReportsNothingScannedOrDeleted(): void
    {
        $this->assertSame(['scanned' => 0, 'deleted' => 0], cleanCache($this->dir, 3600));
    }

    public function testExpiredFilesAreDeleted(): void
    {
        $old = $this->makeFile('old.json', 7200);

        $report = cleanCache($this->dir, 3600);

        $this->assertSame(['scanned' => 1, 'deleted' => 1], $report);
        $this->assertFileDoesNotExist($old);
    }

    public function testFreshFilesAreKept(): void
    {
        $fresh = $this->makeFile('fresh.json', 60);

        $report = cleanCache($this->dir, 3600);

        $this->assertSame(['scanned' => 1, 'deleted' => 0], $report);
        $this->assertFileExists($fresh);
    }

    public function testFileExactlyAtLifetimeIsDeleted(): void
    {
        $this->makeFile('boundary.json', 3600);

        $this->assertSame(['scanned' => 1, 'deleted' => 1], cleanCache($this->dir, 3600));
    }

    public function testMixedDirectoryDeletesOnlyExpiredFiles(): void
    {
        $this->makeFile('a.json', 7200);
        $this->makeFile('b.json', 10800);
        $fresh = $this->makeFile('c.json', 10);

        $report = cleanCache($this->dir, 3600);

        $this->assertSame(['scanned' => 3, 'deleted' => 2], $report);
        $this->assertFileExists($fresh);
    }

    public function testSubdirectoriesAreNotScannedOrRemoved(): void
    {
        $sub = $this->dir . 'nested';
        mkdir($sub);
        touch($sub, time() - 99999);

        $report = cleanCache($this->dir, 3600);

        $this->assertSame(['scanned' => 0, 'deleted' => 0], $report);
        $this->assertDirectoryExists($sub);
    }
}
