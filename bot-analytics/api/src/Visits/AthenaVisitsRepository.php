<?php declare(strict_types = 1);

namespace App\Visits;

use App\Athena\AthenaRepository;
use RuntimeException;

final readonly class AthenaVisitsRepository implements VisitsRepository
{
    /** API Gateway gives up after 30 seconds. */
    private const int MAX_SECONDS = 24;

    public function __construct(private AthenaRepository $athena)
    {
    }

    public function find(VisitsQuery $query): VisitsResponse
    {
        $id = $this->athena->start(VisitsSql::of($query));
        if (!$this->athena->wait($id, self::MAX_SECONDS)) {
            throw new RuntimeException(sprintf('Athena query %s takes too long.', $id));
        }

        return Visits::of($this->athena->rows($id));
    }
}
