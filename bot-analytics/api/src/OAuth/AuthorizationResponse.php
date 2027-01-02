<?php declare(strict_types = 1);

namespace App\OAuth;

final readonly class AuthorizationResponse
{
    /** @param string $redirectUrl the callback of claude.ai with the code */
    public function __construct(public string $redirectUrl)
    {
    }
}
