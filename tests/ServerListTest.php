<?php

use PHPUnit\Framework\TestCase;

class ServerListTest extends TestCase
{
    /**
     * @return array<string, string> label => decoded url
     */
    private function decode(array $servers): array
    {
        $urls = [];
        foreach ($servers as $server) {
            $urls[$server['label']] = base64_decode($server['data']);
        }
        return $urls;
    }

    public function testMovieWithImdbIdExposesFourServers(): void
    {
        $servers = buildServerList('550', 'movie', 1, 1, 'tt0137523', 'https://superembed.example/final');

        $this->assertSame([
            'Server 1 (Fast HD)',
            'Server 2 (Multi-Lang)',
            'Server 3 (Stable)',
            'Server 4 (Premium)',
        ], array_column($servers, 'label'));
    }

    public function testMovieUrlsUseTmdbAndImdbIdsInTheExpectedPatterns(): void
    {
        $urls = $this->decode(
            buildServerList('550', 'movie', 1, 1, 'tt0137523', 'https://superembed.example/final')
        );

        $this->assertSame('https://vidsrc.xyz/embed/movie/550', $urls['Server 1 (Fast HD)']);
        $this->assertSame('https://superembed.example/final', $urls['Server 2 (Multi-Lang)']);
        $this->assertSame('https://www.2embed.cc/embed/tt0137523', $urls['Server 3 (Stable)']);
        $this->assertSame('https://godriveplayer.com/player.php?imdb=tt0137523', $urls['Server 4 (Premium)']);
    }

    public function testTvUrlsCarrySeasonAndEpisode(): void
    {
        $urls = $this->decode(buildServerList('1399', 'tv', 2, 5, 'tt0944947', null));

        $this->assertSame('https://vidsrc.xyz/embed/tv/1399/2/5', $urls['Server 1 (Fast HD)']);
        $this->assertSame('https://vidsrc.to/embed/tv/1399/2/5', $urls['Server 2 (Backup)']);
        $this->assertSame('https://www.2embed.cc/embed/tt0944947&s=2&e=5', $urls['Server 3 (Stable)']);
        $this->assertSame(
            'https://godriveplayer.com/player.php?type=series&tmdb=1399&season=2&episode=5',
            $urls['Server 4 (Premium)']
        );
    }

    public function testUnresolvedSuperEmbedFallsBackToVidsrcToBackup(): void
    {
        $servers = buildServerList('550', 'movie', 1, 1, 'tt0137523', null);
        $urls = $this->decode($servers);

        $this->assertArrayNotHasKey('Server 2 (Multi-Lang)', $urls);
        $this->assertSame('https://vidsrc.to/embed/movie/550', $urls['Server 2 (Backup)']);
    }

    public function testMovieWithoutImdbIdOnlyGetsTmdbBasedServers(): void
    {
        $servers = buildServerList('550', 'movie', 1, 1, null, null);

        $this->assertSame(['Server 1 (Fast HD)', 'Server 2 (Backup)'], array_column($servers, 'label'));
    }

    public function testTvWithoutImdbIdStillGetsGodrivePremiumServer(): void
    {
        $urls = $this->decode(buildServerList('1399', 'tv', 1, 1, null, null));

        $this->assertArrayNotHasKey('Server 3 (Stable)', $urls);
        $this->assertSame(
            'https://godriveplayer.com/player.php?type=series&tmdb=1399&season=1&episode=1',
            $urls['Server 4 (Premium)']
        );
    }

    public function testEveryServerShipsAnIconAndBase64EncodedPayload(): void
    {
        foreach (buildServerList('550', 'movie', 1, 1, 'tt0137523', 'https://superembed.example/final') as $server) {
            $this->assertNotEmpty($server['icon']);
            $this->assertSame($server['data'], base64_encode(base64_decode($server['data'], true)));
        }
    }
}
