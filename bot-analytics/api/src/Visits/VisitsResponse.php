<?php declare(strict_types = 1);

namespace App\Visits;

final readonly class VisitsResponse
{
    /**
     * @param int $total how many there are, including those that are not in the list
     * @param list<VisitResponse> $visits with the most requests
     */
    public function __construct(public int $total, public array $visits)
    {
    }
}
