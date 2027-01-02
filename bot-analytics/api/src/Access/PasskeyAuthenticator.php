<?php declare(strict_types = 1);

namespace App\Access;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Makes sure that the owner has just used the passkey, and for what. */
final readonly class PasskeyAuthenticator
{
    public function __construct(
        private TokenStorage $tokens,
        private PasskeyStorage $passkeys,
        private PasskeyVerifier $verifier,
    ) {
    }

    /**
     * @throws AccessDeniedHttpException
     * @throws InvalidPasskey
     */
    public function authenticate(TokenPurpose $purpose, PasskeyPayload $payload): void
    {
        $passkey = $this->passkeys->find();
        if ($passkey === null || !$this->tokens->take($purpose, $payload->challenge)) {
            throw new AccessDeniedHttpException('The challenge is used or too old, or there is no passkey.');
        }
        if (!$this->passkeys->replace($passkey, by: $this->verifier->signIn($payload->credential, $payload->challenge, $passkey))) {
            throw new AccessDeniedHttpException('The passkey has changed in the meantime.');
        }
    }
}
