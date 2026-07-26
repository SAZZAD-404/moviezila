<?php

use PHPUnit\Framework\TestCase;

class CacheTest extends TestCase
{
    protected function setUp(): void
    {
        if (!is_dir(CACHE_PATH)) {
            mkdir(CACHE_PATH, 0755, true);
        }
        foreach (glob(CACHE_PATH . '*') as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function cacheFile(string $key): string
    {
        return CACHE_PATH . md5($key) . '.json';
    }

    public function testGetCachedReturnsNullWhenNothingIsStored(): void
    {
        $this->assertNull(getCached('missing_key'));
    }

    public function testSaveCachedWritesFileNamedAfterTheHashedKey(): void
    {
        saveCached('det_movie_42', ['title' => 'Movie']);

        $this->assertFileExists($this->cacheFile('det_movie_42'));
    }

    public function testSaveCachedCreatesTheCacheDirectory(): void
    {
        foreach (glob(CACHE_PATH . '*') as $file) {
            unlink($file);
        }
        rmdir(CACHE_PATH);

        saveCached('key', ['a' => 1]);

        $this->assertDirectoryExists(CACHE_PATH);
    }

    public function testGetCachedReturnsDecodedDataForFreshEntry(): void
    {
        $payload = ['results' => [['id' => 7, 'title' => 'Fresh']], 'page' => 1];
        saveCached('disc_movie_1', $payload);

        $this->assertSame($payload, getCached('disc_movie_1', 3600));
    }

    public function testGetCachedIgnoresAndDeletesExpiredEntry(): void
    {
        saveCached('stale_key', ['old' => true]);
        touch($this->cacheFile('stale_key'), time() - 7200);

        $this->assertNull(getCached('stale_key', 3600));
        $this->assertFileDoesNotExist($this->cacheFile('stale_key'));
    }

    public function testGetCachedKeepsEntryThatIsStillInsideItsDuration(): void
    {
        saveCached('long_lived', ['ok' => 1]);
        touch($this->cacheFile('long_lived'), time() - 7200);

        // 24h duration: a 2h old file is still valid (details cache behaviour).
        $this->assertSame(['ok' => 1], getCached('long_lived', 86400));
        $this->assertFileExists($this->cacheFile('long_lived'));
    }

    public function testDifferentKeysDoNotCollide(): void
    {
        saveCached('det_movie_1', ['id' => 1]);
        saveCached('det_tv_1', ['id' => 2]);

        $this->assertSame(['id' => 1], getCached('det_movie_1'));
        $this->assertSame(['id' => 2], getCached('det_tv_1'));
    }
}
