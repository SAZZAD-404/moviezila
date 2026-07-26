<?php

use PHPUnit\Framework\TestCase;

class SearchFilterTest extends TestCase
{
    public function testKeepsOnlyMovieAndTvResults(): void
    {
        $data = ['results' => [
            ['id' => 1, 'media_type' => 'movie'],
            ['id' => 2, 'media_type' => 'person'],
            ['id' => 3, 'media_type' => 'tv'],
            ['id' => 4, 'media_type' => 'collection'],
        ]];

        $filtered = filterSearchResults($data);

        $this->assertSame([1, 3], array_column($filtered['results'], 'id'));
    }

    public function testDropsResultsWithoutMediaType(): void
    {
        $data = ['results' => [['id' => 1], ['id' => 2, 'media_type' => 'tv']]];

        $this->assertSame([2], array_column(filterSearchResults($data)['results'], 'id'));
    }

    public function testResultKeysAreReindexedForJsonArrayOutput(): void
    {
        $data = ['results' => [
            ['id' => 1, 'media_type' => 'person'],
            ['id' => 2, 'media_type' => 'movie'],
        ]];

        $filtered = filterSearchResults($data);

        $this->assertSame([0], array_keys($filtered['results']));
        $this->assertStringContainsString('"results":[{', json_encode($filtered));
    }

    public function testOtherKeysArePreserved(): void
    {
        $data = ['page' => 2, 'total_results' => 9, 'results' => [['id' => 1, 'media_type' => 'movie']]];

        $filtered = filterSearchResults($data);

        $this->assertSame(2, $filtered['page']);
        $this->assertSame(9, $filtered['total_results']);
    }

    public function testPayloadWithoutResultsIsReturnedUnchanged(): void
    {
        $data = ['status_message' => 'Invalid API key'];

        $this->assertSame($data, filterSearchResults($data));
    }

    public function testNullPayloadIsPassedThrough(): void
    {
        $this->assertNull(filterSearchResults(null));
    }

    public function testEmptyResultListStaysEmpty(): void
    {
        $this->assertSame([], filterSearchResults(['results' => []])['results']);
    }
}
