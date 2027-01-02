<?php declare(strict_types = 1);

namespace App\OAuth;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/** Tells claude.ai where to send the owner and where to get a token. */
#[AsController]
final readonly class MetadataController
{
    /** RFC 9728 puts the path of the resource at the end. */
    public const string RESOURCE_PATH = '/.well-known/oauth-protected-resource/api/mcp/claude';

    public function __construct(private Issuer $issuer)
    {
    }

    #[Route(self::RESOURCE_PATH, name: 'oauth_resource', methods: ['GET'], format: 'json')]
    public function resource(): JsonResponse
    {
        return new JsonResponse([
            'resource' => $this->issuer->resource,
            'authorization_servers' => [$this->issuer->url],
            'bearer_methods_supported' => ['header'],
        ]);
    }

    /** RFC 8414 */
    #[Route('/.well-known/oauth-authorization-server', name: 'oauth_server', methods: ['GET'], format: 'json')]
    public function server(): JsonResponse
    {
        return new JsonResponse([
            'issuer' => $this->issuer->url,
            // a page of the app, see AuthorizationPage.tsx
            'authorization_endpoint' => $this->issuer->url . '/oauth/authorize',
            'token_endpoint' => $this->issuer->url . '/api/oauth/token',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            // claude.ai sends its published client_id only when it finds both of these
            'token_endpoint_auth_methods_supported' => ['none'],
            'client_id_metadata_document_supported' => true,
            'code_challenge_methods_supported' => ['S256'],
            'authorization_response_iss_parameter_supported' => true,
        ]);
    }
}
