<?php

use PHPUnit\Framework\TestCase;

class SuperEmbedUrlTest extends TestCase
{
    public function testMovieUrlCarriesBothIdsAndSourcesToggle(): void
    {
        $url = buildSuperEmbedUrl('tt0137523', '550', 1, 1, 'movie');

        $this->assertSame(
            'https://getsuperembed.link/?video_id=tt0137523&tmdb=550&player_sources_toggle_type=2',
            $url
        );
    }

    public function testTvUrlAddsSeasonAndEpisode(): void
    {
        $url = buildSuperEmbedUrl('tt0944947', '1399', 2, 5, 'tv');

        $this->assertStringContainsString('&s=2&e=5', $url);
    }

    public function testMovieUrlOmitsSeasonAndEpisode(): void
    {
        $url = buildSuperEmbedUrl('tt0137523', '550', 2, 5, 'movie');

        $this->assertStringNotContainsString('&s=', $url);
        $this->assertStringNotContainsString('&e=', $url);
    }

    public function testMissingImdbIdStillBuildsATmdbOnlyUrl(): void
    {
        $url = buildSuperEmbedUrl(null, '550', 1, 1, 'movie');

        $this->assertSame(
            'https://getsuperembed.link/?tmdb=550&player_sources_toggle_type=2',
            $url
        );
    }

    public function testNullWhenNeitherIdIsKnown(): void
    {
        $this->assertNull(buildSuperEmbedUrl(null, null, 1, 1, 'movie'));
        $this->assertNull(buildSuperEmbedUrl('', '', 1, 1, 'tv'));
    }
}
