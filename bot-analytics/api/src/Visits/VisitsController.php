<?php declare(strict_types = 1);

namespace App\Visits;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class VisitsController
{
    public function __construct(private VisitsRepository $visits)
    {
    }

    #[Route('/api/visits', name: 'visits', methods: ['GET'], format: 'json')]
    #[Serialize]
    public function __invoke(
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        VisitsQuery $query,
    ): VisitsResponse {
        return $this->visits->find($query);
    }
}
