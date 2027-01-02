<?php declare(strict_types = 1);

namespace App\OAuth;

use App\Access\Token;

final readonly class Tokens
{
    public function __construct(public Token $accessToken, public string $refreshToken)
    {
    }
}
