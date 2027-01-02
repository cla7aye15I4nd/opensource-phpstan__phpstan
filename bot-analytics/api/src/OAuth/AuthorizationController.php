<?php declare(strict_types = 1);

namespace App\OAuth;

use App\Access\PasskeyAuthenticator;
use App\Access\PasskeyPayload;
use App\Access\PasskeyVerifier;
use App\Access\TokenPurpose;
use App\Access\TokenStorage;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The page /oauth/authorize of the app calls it with the query that claude.ai sent. Being signed in is not enough to
 * connect Claude, and not needed either: the owner allows each request with the passkey.
 */
#[AsController]
final readonly class AuthorizationController
{
    public function __construct(
        private TokenStorage $tokens,
        private PasskeyVerifier $verifier,
        private PasskeyAuthenticator $passkey,
        private ConnectionStorage $connection,
        private Issuer $issuer,
    ) {
    }

    #[Route('/api/oauth/authorization/challenge', name: 'authorization_challenge', methods: ['POST'], format: 'json')]
    #[Serialize]
    public function challenge(Request $request): AuthorizationChallengeResponse
    {
        $authorization = AuthorizationRequest::fromQuery($request->query, $this->issuer);

        return new AuthorizationChallengeResponse(
            $this->tokens->issue(TokenPurpose::Authorization, $authorization->challengePrefix())->secret,
            $this->verifier->domain,
            $authorization->callback(['error' => 'access_denied']),
        );
    }

    #[Route('/api/oauth/authorization', name: 'authorization', methods: ['POST'], format: 'json')]
    #[Serialize(headers: ['Cache-Control' => 'no-store'])]
    public function allow(Request $request, #[MapRequestPayload(acceptFormat: 'json')] PasskeyPayload $payload): AuthorizationResponse
    {
        $authorization = AuthorizationRequest::fromQuery($request->query, $this->issuer);
        if (!str_starts_with($payload->challenge, $authorization->challengePrefix())) {
            throw new AccessDeniedHttpException('The challenge is for another request.');
        }
        $this->passkey->authenticate(TokenPurpose::Authorization, $payload);

        return new AuthorizationResponse($authorization->callback(['code' => $this->connection->open($authorization->codeChallenge)]));
    }
}
