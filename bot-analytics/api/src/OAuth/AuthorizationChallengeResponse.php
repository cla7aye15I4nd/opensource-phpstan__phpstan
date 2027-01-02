<?php declare(strict_types = 1);

namespace App\OAuth;

final readonly class AuthorizationChallengeResponse
{
    /** @param string $deniedUrl where to go when the owner refuses */
    public function __construct(public string $challenge, public string $domain, public string $deniedUrl)
    {
    }
}
