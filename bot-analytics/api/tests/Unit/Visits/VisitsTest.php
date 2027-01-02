<?php declare(strict_types = 1);

namespace App\Tests\Unit\Visits;

use App\Traffic\Audience;
use App\Traffic\Bot;
use App\Visits\VisitResponse;
use App\Visits\Visits;
use App\Visits\VisitsResponse;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Visits::class)]
#[UsesClass(Bot::class)]
final class VisitsTest extends TestCase
{
    private const array COLUMNS = ['started', 'seconds', 'audience', 'bot', 'user_agent', 'signature_agent', 'asn', 'country', 'requests', 'pages', 'not_found', 'markdown', 'assets', 'read_robots_txt', 'read_sitemap', 'visited', 'total'];

    public function testReadsRows(): void
    {
        self::assertEquals(new VisitsResponse(1176, [
            new VisitResponse(new DateTimeImmutable('2027-01-02 13:03:04 UTC'), 1953, Audience::OtherBots, Bot::Other, 'Other declared bots', 'SledBot/1.0', 'https://sled.run', '24940', 'FI', 906, 905, 8, 1, 2, true, false, ['/', '/a,b']),
            new VisitResponse(new DateTimeImmutable('2027-01-02 11:00:00 UTC'), 0, Audience::Scripts, Bot::Scripts, 'curl, libraries and unknown clients', '-', '', '', '', 3, 2, 0, 0, 0, false, true, ['/c']),
        ]), Visits::of([
            self::COLUMNS,
            ['2027-01-02 13:03:04.000', '1953', 'other_bots', 'other-bots', 'SledBot/1.0', '"https://sled.run"', '24940', 'FI', '906', '905', '8', '1', '2', 'true', 'false', '["/","/a,b"]', '1176'],
            ['2027-01-02 11:00:00.000', '0', 'scripts', 'scripts', '-', null, null, '', '3', '2', '0', '0', '0', 'false', 'true', '["/c"]', '1176'],
        ]));
    }

    public function testNobodyCame(): void
    {
        self::assertEquals(new VisitsResponse(0, []), Visits::of([self::COLUMNS]));
    }
}
