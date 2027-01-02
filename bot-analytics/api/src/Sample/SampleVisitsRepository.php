<?php declare(strict_types = 1);

namespace App\Sample;

use App\Traffic\Bot;
use App\Visits\VisitResponse;
use App\Visits\VisitsQuery;
use App\Visits\VisitsRepository;
use App\Visits\VisitsResponse;

/** Made-up visits for development and tests, the same ones on each day. */
final readonly class SampleVisitsRepository implements VisitsRepository
{
    private const array PAGES = ['/', '/user-guide/getting-started', '/config-reference', '/user-guide/rule-levels', '/error-identifiers/argument.type', '/llms.txt'];

    public function find(VisitsQuery $query): VisitsResponse
    {
        $visits = [];
        for ($day = $query->from; $day <= $query->to; $day = $day->modify('+1 day')) {
            foreach ([
                [Bot::Other, 'Mozilla/5.0 (compatible; ExampleBot/1.0; +https://example.com/bot)', 'https://example.com', 1953, 905, 8, 0, 0, self::PAGES],
                [Bot::Scripts, 'python-requests/2.27.1', '', 473, 210, 209, 0, 0, ['/wp-login.php', '/.env', '/.git/config', '/backup.zip']],
                [Bot::Scripts, 'curl/8.14.1', '', 742, 9, 0, 0, 0, self::PAGES],
                [Bot::Scripts, 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/149.0.0.0 Safari/537.36', '', 18, 2, 0, 0, 31, ['/try', '/']],
                [Bot::MarkdownBrowser, 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/143.0.0.0 Safari/537.36', '', 565, 5, 1, 5, 0, self::PAGES],
                [Bot::ClaudeUser, 'Claude-User (claude-code/2.1; +https://support.anthropic.com/)', '', 0, 1, 0, 1, 0, ['/error-identifiers/argument.type']],
            ] as $i => [$bot, $userAgent, $signatureAgent, $seconds, $requests, $notFound, $markdown, $assets, $visited]) {
                if (($query->audience ?? $bot->audience()) === $bot->audience() && ($query->bot ?? $bot) === $bot) {
                    $visits[] = new VisitResponse(
                        $day->setTime(9 + $i, 13),
                        $seconds,
                        $bot->audience(),
                        $bot,
                        $bot->label(),
                        $userAgent,
                        $signatureAgent,
                        '24940',
                        'DE',
                        $requests,
                        max(count($visited), $requests - 1),
                        $notFound,
                        $markdown,
                        $assets,
                        $bot === Bot::Other,
                        $bot === Bot::Other,
                        $visited,
                    );
                }
            }
        }
        usort($visits, static fn (VisitResponse $a, VisitResponse $b) => [$b->requests, $b->started] <=> [$a->requests, $a->started]);

        return new VisitsResponse(count($visits), $visits);
    }
}
