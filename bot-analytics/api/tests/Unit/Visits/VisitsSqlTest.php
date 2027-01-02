<?php declare(strict_types = 1);

namespace App\Tests\Unit\Visits;

use App\Traffic\Audience;
use App\Traffic\Bot;
use App\Visits\VisitsQuery;
use App\Visits\VisitsSql;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(VisitsSql::class)]
#[UsesClass(VisitsQuery::class)]
final class VisitsSqlTest extends TestCase
{
    public function testReadsOnlyTheLogsOfThePeriod(): void
    {
        self::assertSame(<<<'SQL'
            SELECT started, seconds, audience, bot, user_agent, signature_agent, asn, country, requests, pages, not_found,
                markdown, assets, read_robots_txt, read_sitemap, json_format(CAST(visited AS json)) AS visited, count(*) OVER () AS total
            FROM phpstan_org.visits
            WHERE day BETWEEN '2026/12/30' AND '2027/01/02'
            ORDER BY requests DESC, started DESC
            LIMIT 200
            SQL, VisitsSql::of(new VisitsQuery(new DateTimeImmutable('2026-12-30 UTC'), new DateTimeImmutable('2027-01-02 UTC'))));
    }

    public function testFilters(): void
    {
        $day = new DateTimeImmutable('2027-01-02 UTC');

        self::assertStringContainsString(
            "'2027/01/02' AND audience = 'ai_agents' AND bot = 'Claude-User'\n",
            VisitsSql::of(new VisitsQuery($day, $day, Audience::AiAgents, Bot::ClaudeUser)),
        );
    }
}
