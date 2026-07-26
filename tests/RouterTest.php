<?php

use PHPUnit\Framework\TestCase;

/**
 * Covers the routing/serving paths that can be exercised without hitting TMDB,
 * i.e. the unknown-action branch and the warm-cache short circuits.
 */
class RouterTest extends TestCase
{
    protected function setUp(): void
    {
        if (!is_dir(CACHE_PATH)) {
            mkdir(CACHE_PATH, 0755, true);
        }
        $_GET = [];
    }

    protected function tearDown(): void
    {
        foreach (glob(CACHE_PATH . '*') as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $_GET = [];
    }

    private function capture(callable $fn): string
    {
        ob_start();
        $fn();
        return ob_get_clean();
    }

    public function testUnknownActionReturnsErrorStatus(): void
    {
        $_GET = ['action' => 'nope'];

        $this->assertSame('{"status":"error"}', $this->capture('routeRequest'));
    }

    public function testMissingActionReturnsErrorStatus(): void
    {
        $this->assertSame('{"status":"error"}', $this->capture('routeRequest'));
    }

    public function testDetailsActionIsServedFromCache(): void
    {
        $_GET = ['action' => 'details', 'id' => '550', 'type' => 'movie'];
        saveCached('det_movie_550', ['id' => 550, 'title' => 'Fight Club']);

        $output = $this->capture('routeRequest');

        $this->assertSame(['id' => 550, 'title' => 'Fight Club'], json_decode($output, true));
    }

    public function testDiscoverActionIsServedFromCacheKeyedByQueryString(): void
    {
        $_GET = ['action' => 'discover', 'type' => 'tv', 'page' => 2];
        saveCached('disc_tv_2_' . http_build_query($_GET), ['page' => 2, 'results' => []]);

        $output = $this->capture('routeRequest');

        $this->assertSame(['page' => 2, 'results' => []], json_decode($output, true));
    }

    public function testSeasonDetailsActionIsServedFromCache(): void
    {
        $_GET = ['action' => 'season_details', 'id' => '1399', 's' => 3];
        saveCached('sea_1399_3', ['season_number' => 3]);

        $output = $this->capture('routeRequest');

        $this->assertSame(['season_number' => 3], json_decode($output, true));
    }

    public function testTvDetailsAndMovieDetailsUseSeparateCacheEntries(): void
    {
        saveCached('det_movie_1', ['kind' => 'movie']);
        saveCached('det_tv_1', ['kind' => 'tv']);

        $_GET = ['action' => 'details', 'id' => '1', 'type' => 'tv'];
        $output = $this->capture('routeRequest');

        $this->assertSame(['kind' => 'tv'], json_decode($output, true));
    }
}
