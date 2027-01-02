<?php declare(strict_types = 1);

namespace App\Visits;

/** Reads the view from website/infra, which says what a visit is. Visits reads the result. */
final readonly class VisitsSql
{
    private const int MAX_VISITS = 200;

    public static function of(VisitsQuery $query): string
    {
        return strtr(
            <<<'SQL'
                SELECT started, seconds, audience, bot, user_agent, signature_agent, asn, country, requests, pages, not_found,
                    markdown, assets, read_robots_txt, read_sitemap, json_format(CAST(visited AS json)) AS visited, count(*) OVER () AS total
                FROM phpstan_org.visits
                WHERE day BETWEEN '{from}' AND '{to}'{filters}
                ORDER BY requests DESC, started DESC
                LIMIT {max_visits}
                SQL,
            [
                '{from}' => $query->from->format('Y/m/d'),
                '{to}' => $query->to->format('Y/m/d'),
                // the values of enums have no quotes
                '{filters}' => ($query->audience === null ? '' : sprintf(" AND audience = '%s'", $query->audience->value))
                    . ($query->bot === null ? '' : sprintf(" AND bot = '%s'", $query->bot->value)),
                '{max_visits}' => self::MAX_VISITS,
            ],
        );
    }
}
