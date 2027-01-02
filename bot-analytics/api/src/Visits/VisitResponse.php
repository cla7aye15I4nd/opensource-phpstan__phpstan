<?php declare(strict_types = 1);

namespace App\Visits;

use App\Traffic\Audience;
use App\Traffic\Bot;
use DateTimeImmutable;

/** Requests from one IP address with one User-Agent, until it is silent for 30 minutes or the day ends. */
final readonly class VisitResponse
{
    /**
     * @param int $seconds from the first request to the last one
     * @param string $signatureAgent who the client says it is in a signed request, whose signature nobody checks; or empty
     * @param string $network number of the autonomous system
     * @param int $requests for pages
     * @param int $pages different ones
     * @param int $assets a browser loads them, a script does not
     * @param list<string> $visited the first 50 pages
     */
    public function __construct(
        public DateTimeImmutable $started,
        public int $seconds,
        public Audience $audience,
        public Bot $bot,
        public string $label,
        public string $userAgent,
        public string $signatureAgent,
        public string $network,
        public string $country,
        public int $requests,
        public int $pages,
        public int $notFound,
        public int $markdown,
        public int $assets,
        public bool $readRobotsTxt,
        public bool $readSitemap,
        public array $visited,
    ) {
    }
}
