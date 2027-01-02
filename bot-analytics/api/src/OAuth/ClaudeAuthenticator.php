<?php declare(strict_types = 1);

namespace App\OAuth;

use SensitiveParameter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Lets claude.ai in to its MCP server with an access token. Without one, it says where to get it. The option
 * resource_metadata of Symfony would do that with the host of API Gateway, which is not the one that claude.ai knows.
 */
final readonly class ClaudeAuthenticator implements AccessTokenHandlerInterface, AuthenticationEntryPointInterface, AuthenticationFailureHandlerInterface
{
    public function __construct(private ConnectionStorage $connection, private Issuer $issuer)
    {
    }

    public function getUserBadgeFrom(#[SensitiveParameter] string $accessToken): UserBadge
    {
        if (!$this->connection->accepts($accessToken)) {
            throw new BadCredentialsException('The access token is not valid.');
        }

        return new UserBadge('claude.ai', static fn (string $identifier) => new InMemoryUser($identifier, null, ['ROLE_CLAUDE']));
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return $this->refuse('');
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return $this->refuse('error="invalid_token", ');
    }

    private function refuse(string $error): Response
    {
        return new Response(status: Response::HTTP_UNAUTHORIZED, headers: [
            'WWW-Authenticate' => sprintf('Bearer %sresource_metadata="%s%s"', $error, $this->issuer->url, MetadataController::RESOURCE_PATH),
        ]);
    }
}
