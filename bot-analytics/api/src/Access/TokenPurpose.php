<?php declare(strict_types = 1);

namespace App\Access;

use DateTimeImmutable;

enum TokenPurpose: string
{
    /** Signed by a passkey that is being created. Only the setup code gives it. */
    case Registration = 'registration';

    /** Signed by the passkey to sign in. */
    case SignIn = 'sign-in';

    /** Held by the cookie of a signed-in browser. */
    case Session = 'session';

    /** Signed by the passkey to let claude.ai use the MCP server. */
    case Authorization = 'authorization';

    /** Sent by claude.ai with each request for the MCP server. */
    case AccessToken = 'access-token';

    public function expiresAt(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->modify(match ($this) {
            self::Registration, self::SignIn, self::Authorization => '+5 minutes',
            self::Session => '+28 days',
            self::AccessToken => '+1 hour',
        });
    }
}
