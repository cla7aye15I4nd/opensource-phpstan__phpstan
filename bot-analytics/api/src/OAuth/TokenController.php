<?php declare(strict_types = 1);

namespace App\OAuth;

use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * claude.ai exchanges the authorization code and later each refresh token here (RFC 6749). It has no secret: PKCE proves
 * that it is the one that sent the owner to /oauth/authorize.
 */
#[AsController]
final readonly class TokenController
{
    public function __construct(
        private ConnectionStorage $connection,
        private Issuer $issuer,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/api/oauth/token', name: 'oauth_token', methods: ['POST'], format: 'json')]
    public function __invoke(Request $request): JsonResponse
    {
        $form = $request->request;
        if ($form->getString('client_id') !== AuthorizationRequest::CLIENT_ID) {
            return $this->refuse('invalid_client');
        }
        if ($form->getString('resource', $this->issuer->resource) !== $this->issuer->resource) {
            return $this->refuse('invalid_target');
        }

        switch ($form->getString('grant_type')) {
            case 'authorization_code':
                if ($form->getString('redirect_uri', AuthorizationRequest::REDIRECT_URI) !== AuthorizationRequest::REDIRECT_URI) {
                    return $this->refuse('invalid_grant');
                }
                $tokens = $this->connection->redeem($form->getString('code'), $form->getString('code_verifier'));
                break;
            case 'refresh_token':
                $tokens = $this->connection->refresh($form->getString('refresh_token'));
                break;
            default:
                return $this->refuse('unsupported_grant_type');
        }

        return $tokens === null ? $this->refuse('invalid_grant') : $this->answer([
            'access_token' => $tokens->accessToken->secret,
            'token_type' => 'Bearer',
            'expires_in' => $tokens->accessToken->expiresAt->getTimestamp() - $this->clock->now()->getTimestamp(),
            'refresh_token' => $tokens->refreshToken,
        ], Response::HTTP_OK);
    }

    private function refuse(string $error): JsonResponse
    {
        return $this->answer(['error' => $error], Response::HTTP_BAD_REQUEST);
    }

    /** @param array<string, string|int> $data */
    private function answer(array $data, int $status): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store']);
    }
}
