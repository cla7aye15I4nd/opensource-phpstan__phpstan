<?php declare(strict_types = 1);

namespace App\Visits;

use App\Traffic\Audience;
use App\Traffic\Bot;
use DateTimeImmutable;
use DateTimeZone;

/** Puts together the result of VisitsSql. */
final readonly class Visits
{
    /** @param iterable<list<string|null>> $rows the first one has the names of the columns */
    public static function of(iterable $rows): VisitsResponse
    {
        $visits = [];
        $total = 0;
        foreach ($rows as $row) {
            if ($row[0] === 'started') {
                continue;
            }

            [$started, $seconds, $audience, $bot, $userAgent, $signatureAgent, $network, $country, $requests, $pages, $notFound,
                $markdown, $assets, $readRobotsTxt, $readSitemap, $visited, $total] = array_map(strval(...), $row);
            $bot = Bot::from($bot);
            $visits[] = new VisitResponse(
                new DateTimeImmutable($started, new DateTimeZone('UTC')),
                (int) $seconds,
                Audience::from($audience),
                $bot,
                $bot->label(),
                $userAgent,
                // a quoted string in the header
                trim($signatureAgent, '"'),
                $network,
                $country,
                (int) $requests,
                (int) $pages,
                (int) $notFound,
                (int) $markdown,
                (int) $assets,
                $readRobotsTxt === 'true',
                $readSitemap === 'true',
                array_values(array_filter((array) json_decode($visited, true), is_string(...))),
            );
        }

        return new VisitsResponse((int) $total, $visits);
    }
}
