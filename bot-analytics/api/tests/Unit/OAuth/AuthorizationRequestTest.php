<?php declare(strict_types = 1);

namespace App\Tests\Unit\OAuth;

use App\OAuth\AuthorizationRequest;
use App\OAuth\InvalidAuthorizationRequest;
use App\OAuth\Issuer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;

#[CoversClass(AuthorizationRequest::class)]
#[CoversClass(Issuer::class)]
final class AuthorizationRequestTest extends TestCase
{
    private const array QUERY = [
        'response_type' => 'code',
        'client_id' => 'https://claude.ai/oauth/mcp-oauth-client-metadata',
        'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
        'code_challenge' => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
        'code_challenge_method' => 'S256',
        'state' => 'a&b',
        'resource' => 'https://analytics.example.com/api/mcp/claude',
    ];

    public function testAnswersToClaude(): void
    {
        $request = self::request(self::QUERY);

        self::assertSame('E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', $request->codeChallenge);
        self::assertSame('E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM.', $request->challengePrefix());
        self::assertSame(
            'https://claude.ai/api/mcp/auth_callback?code=x&state=a%26b&iss=https%3A%2F%2Fanalytics.example.com',
            $request->callback(['code' => 'x']),
        );
    }

    /** Clients from before RFC 8707 do not send it. */
    public function testTheResourceIsOptional(): void
    {
        self::assertSame(self::QUERY['code_challenge'], self::request(array_diff_key(self::QUERY, ['resource' => true]))->codeChallenge);
    }

    /** @param array<string, string> $change */
    #[DataProvider('otherRequests')]
    public function testRefusesOtherRequests(array $change, string $message): void
    {
        $this->expectException(InvalidAuthorizationRequest::class);
        $this->expectExceptionMessageIsOrContains($message);

        self::request($change + self::QUERY);
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function otherRequests(): iterable
    {
        yield 'another client' => [['client_id' => 'https://example.com/client'], 'client_id'];
        yield 'another callback' => [['redirect_uri' => 'https://example.com/callback'], 'redirect_uri'];
        yield 'a callback that only starts the same' => [['redirect_uri' => 'https://claude.ai/api/mcp/auth_callback/../x'], 'redirect_uri'];
        yield 'a token without a code' => [['response_type' => 'token'], 'response_type'];
        yield 'PKCE without a hash' => [['code_challenge_method' => 'plain'], 'code_challenge_method'];
        yield 'the server for Amp' => [['resource' => 'https://analytics.example.com/api/mcp'], 'another server'];
        yield 'no PKCE' => [['code_challenge' => ''], 'not a hash'];
        yield 'a longer code challenge' => [['code_challenge' => str_repeat('a', 44)], 'not a hash'];
        yield 'something before the code challenge' => [['code_challenge' => '.' . str_repeat('a', 43)], 'not a hash'];
        yield 'a new line after the code challenge' => [['code_challenge' => str_repeat('a', 43) . "\n"], 'not a hash'];
    }

    /** @param array<string, string> $query */
    private static function request(array $query): AuthorizationRequest
    {
        return AuthorizationRequest::fromQuery(new InputBag($query), new Issuer('https://analytics.example.com'));
    }
}
