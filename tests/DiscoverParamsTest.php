<?php

use PHPUnit\Framework\TestCase;

class DiscoverParamsTest extends TestCase
{
    public function testDefaultsForMovies(): void
    {
        $params = buildDiscoverParams(1, 'movie', []);

        $this->assertSame([
            'api_key' => TMDB_API_KEY,
            'page' => 1,
            'language' => 'en-US',
            'sort_by' => 'popularity.desc',
            'include_adult' => false,
            'with_genres' => '',
        ], $params);
    }

    public function testSortAndGenreComeFromTheRequest(): void
    {
        $params = buildDiscoverParams(3, 'movie', ['sort' => 'vote_average.desc', 'genre' => '28,12']);

        $this->assertSame('vote_average.desc', $params['sort_by']);
        $this->assertSame('28,12', $params['with_genres']);
        $this->assertSame(3, $params['page']);
    }

    public function testYearMapsToPrimaryReleaseYearForMovies(): void
    {
        $params = buildDiscoverParams(1, 'movie', ['year' => '2024']);

        $this->assertSame('2024', $params['primary_release_year']);
        $this->assertArrayNotHasKey('first_air_date_year', $params);
    }

    public function testYearMapsToFirstAirDateYearForTv(): void
    {
        $params = buildDiscoverParams(1, 'tv', ['year' => '2024']);

        $this->assertSame('2024', $params['first_air_date_year']);
        $this->assertArrayNotHasKey('primary_release_year', $params);
    }

    public function testEmptyYearIsIgnored(): void
    {
        $params = buildDiscoverParams(1, 'movie', ['year' => '']);

        $this->assertArrayNotHasKey('primary_release_year', $params);
    }

    public function testAdultContentIsAlwaysExcluded(): void
    {
        $params = buildDiscoverParams(1, 'movie', ['include_adult' => true]);

        $this->assertFalse($params['include_adult']);
    }
}
