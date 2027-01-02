<?php declare(strict_types = 1);

namespace App\Visits;

/** Visits of bots and scripts. People, our own traffic and ChatGPT-User, which has no stable IP address, are left out. */
interface VisitsRepository
{
    public function find(VisitsQuery $query): VisitsResponse;
}
