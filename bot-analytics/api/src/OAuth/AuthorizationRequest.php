<?php declare(strict_types = 1);

namespace App\OAuth;

use Symfony\Component\HttpFoundation\InputBag;

/**
 * What claude.ai asks for when it sends the owner to /oauth/authorize. It is the only client, so its id and its callback
 * are constants: nobody can register another client, and a code never goes to another address.
 *
 * @see https://claude.com/docs/connectors/building/authentication
 */
final readonly class AuthorizationRequest
{
    /** The address of the document where claude.ai publishes its callback. */
    public const string CLIENT_ID = 'https://claude.ai/oauth/mcp-oauth-client-metadata';
    public const string REDIRECT_URI = 'https://claude.ai/api/mcp/auth_callback';

    private function __construct(public string $codeChallenge, private string $state, private Issuer $issuer)
    {
    }

    /**
     * @param InputBag<string> $query
     * @throws InvalidAuthorizationRequest
     */
    public static function fromQuery(InputBag $query, Issuer $issuer): self
    {
        $required = [
            'client_id' => self::CLIENT_ID,
            'redirect_uri' => self::REDIRECT_URI,
            'response_type' => 'code',
            'code_challenge_method' => 'S256',
        ];
        foreach ($required as $name => $value) {
            if ($query->getString($name) !== $value) {
                throw new InvalidAuthorizationRequest(sprintf('The parameter %s is not the allowed one.', $name));
            }
        }
        if ($query->getString('resource', $issuer->resource) !== $issuer->resource) {
            throw new InvalidAuthorizationRequest('The request is for another server.');
        }
        $codeChallenge = $query->getString('code_challenge');
        if (preg_match('~^[\w-]{43}$~D', $codeChallenge) !== 1) {
            throw new InvalidAuthorizationRequest('The code challenge is not a hash.');
        }

        return new self($codeChallenge, $query->getString('state'), $issuer);
    }

    /**
     * The passkey signs a challenge that starts with it, so the signature allows only this request.
     */
    public function challengePrefix(): string
    {
        return $this->codeChallenge . '.';
    }

    /**
     * Where the browser goes with the answer.
     *
     * @param array<string, string> $answer
     */
    public function callback(array $answer): string
    {
        // iss is from RFC 9207
        return self::REDIRECT_URI . '?' . http_build_query([...$answer, 'state' => $this->state, 'iss' => $this->issuer->url]);
    }
}
