<?php declare(strict_types = 1);

namespace App\Tests\Integration;

use App\Athena\AthenaRepository;
use App\Tests\FakeHttpClient;
use App\Traffic\Bot;
use App\Visits\AthenaVisitsRepository;
use App\Visits\VisitsQuery;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
final class VisitsTest extends ApiTestCase
{
    public function testOnlyTheOwnerCanSeeThem(): void
    {
        $this->client->request('GET', '/api/visits?from=2027-01-02&to=2027-01-02');

        self::assertResponseStatusCodeSame(401);
    }

    public function testFiltersByAudience(): void
    {
        $this->signIn();
        $this->client->request('GET', '/api/visits?from=2027-01-02&to=2027-01-02&audience=other_bots');
        $json = (string) $this->client->getResponse()->getContent();

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('{"total":1,"visits":[{"started":"2027-01-02T09:13:00+00:00","seconds":1953,"audience":"other_bots",', $json);
    }

    public function testRejectsALongPeriod(): void
    {
        $this->signIn();
        $this->client->request('GET', '/api/visits?from=2026-12-01&to=2027-01-02');

        self::assertResponseStatusCodeSame(422);
    }

    public function testReadsAthena(): void
    {
        $cells = static fn (string ...$values) => ['Data' => array_map(static fn (string $value) => ['VarCharValue' => $value], $values)];
        FakeHttpClient::$athena = [
            'StartQueryExecution' => ['QueryExecutionId' => 'query-1'],
            'GetQueryExecution' => ['QueryExecution' => ['Status' => ['State' => 'SUCCEEDED']]],
            'GetQueryResults' => ['ResultSet' => ['Rows' => [
                $cells('started', 'seconds'),
                $cells('2027-01-02 10:00:00.000', '5', 'scripts', 'scripts', 'curl/8', '', '1', 'CZ', '2', '2', '0', '0', '0', 'false', 'false', '["/","/try"]', '7'),
            ]]],
        ];
        $day = new DateTimeImmutable('2027-01-02 UTC');
        $visits = new AthenaVisitsRepository(self::getContainer()->get(AthenaRepository::class))->find(new VisitsQuery($day, $day));

        self::assertSame(7, $visits->total);
        self::assertSame(Bot::Scripts, $visits->visits[0]->bot);
        self::assertSame(['/', '/try'], $visits->visits[0]->visited);
    }
}
