<?php declare(strict_types = 1);

namespace App\Tests\Integration;

use App\Tests\Authenticator;
use AsyncAws\DynamoDb\DynamoDbClient;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/** Connects like claude.ai: it finds the OAuth server from the 401, the owner signs with the passkey, and the code becomes tokens. */
#[CoversNothing]
final class ClaudeTest extends ApiTestCase
{
    // both are from RFC 7636, appendix B
    private const string VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
    private const string CODE_CHALLENGE = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

    private const string ORIGIN = 'https://analytics.example.com';
    private const string CLIENT_ID = 'https://claude.ai/oauth/mcp-oauth-client-metadata';
    private const string CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

    /** The tests call localhost, as CloudFront calls API Gateway: the host of the request must not get into the answers. */
    public function testClaudeFindsTheOAuthServerFromTheRefusedRequest(): void
    {
        $this->callMcp(null);
        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('WWW-Authenticate', 'Bearer resource_metadata="' . self::ORIGIN . '/.well-known/oauth-protected-resource/api/mcp/claude"');
        $this->callMcp('wrong');
        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('WWW-Authenticate', 'Bearer error="invalid_token", resource_metadata="' . self::ORIGIN . '/.well-known/oauth-protected-resource/api/mcp/claude"');

        $this->client->request('GET', '/.well-known/oauth-protected-resource/api/mcp/claude');
        $resource = $this->json();
        self::assertSame([self::ORIGIN . '/api/mcp/claude', [self::ORIGIN]], [$resource['resource'], $resource['authorization_servers']]);

        $this->client->request('GET', '/.well-known/oauth-authorization-server');
        $server = $this->json();
        self::assertSame(
            [self::ORIGIN, self::ORIGIN . '/oauth/authorize', self::ORIGIN . '/api/oauth/token'],
            [$server['issuer'], $server['authorization_endpoint'], $server['token_endpoint']],
        );
        self::assertSame(
            [['none'], true, ['S256']],
            [$server['token_endpoint_auth_methods_supported'], $server['client_id_metadata_document_supported'], $server['code_challenge_methods_supported']],
        );
    }

    public function testTheTokenOpensOnlyTheMcpServerForClaude(): void
    {
        $accessToken = $this->connect()['access_token'];
        // creating the passkey signed the browser in
        $this->client->getCookieJar()->clear();

        $this->callMcp($accessToken);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('"name":"saved_queries"', (string) $this->client->getResponse()->getContent());

        $this->callMcp($accessToken, '/api/mcp');
        self::assertResponseStatusCodeSame(401);
        $this->client->request('GET', '/api/report?from=2027-01-01&to=2027-01-02', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $accessToken]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testBeingSignedInIsNotEnough(): void
    {
        $this->setUpPasskey();

        $this->callMcp(null);
        self::assertResponseStatusCodeSame(401);

        $challenge = $this->challenge(self::url('/challenge'));
        $this->post(self::url(), ['challenge' => $challenge, 'credential' => '{}']);
        self::assertResponseStatusCodeSame(403);

        $challenge = $this->challenge(self::url('/challenge'));
        $this->post(self::url(), ['challenge' => $challenge, 'credential' => new Authenticator()->get($challenge)]);
        self::assertResponseStatusCodeSame(403);

        // without the fingerprint, face or PIN
        $this->authenticator->verifiesUser = false;
        $challenge = $this->challenge(self::url('/challenge'));
        $this->post(self::url(), ['challenge' => $challenge, 'credential' => $this->authenticator->get($challenge)]);
        self::assertResponseStatusCodeSame(403);

        self::assertStringNotContainsString('codeChallenge', $this->table());
    }

    public function testNobodyConnectsBeforeThePasskeyIsCreated(): void
    {
        $challenge = $this->challenge(self::url('/challenge'));

        $this->post(self::url(), ['challenge' => $challenge, 'credential' => $this->authenticator->get($challenge)]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testASignatureAllowsOnlyTheRequestThatTheOwnerSaw(): void
    {
        $this->setUpPasskey();

        $challenge = $this->challenge(self::url('/challenge'));
        $payload = ['challenge' => $challenge, 'credential' => $this->authenticator->get($challenge)];
        $this->post(self::url(change: ['code_challenge' => str_repeat('a', 43)]), $payload);
        self::assertResponseStatusCodeSame(403);
        // signing in
        $this->post('/api/session', $payload);
        self::assertResponseStatusCodeSame(403);

        $this->post(self::url(), $payload);
        self::assertResponseIsSuccessful();
        $this->post(self::url(), $payload);
        self::assertResponseStatusCodeSame(403);

        $challenge = $this->challenge('/api/session/challenge');
        $this->post(self::url(), ['challenge' => $challenge, 'credential' => $this->authenticator->get($challenge)]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testRefusesARequestThatIsNotFromClaude(): void
    {
        $this->setUpPasskey();
        $change = ['redirect_uri' => 'https://example.com/callback'];

        $this->post(self::url('/challenge', $change), []);
        self::assertResponseStatusCodeSame(400);
        $challenge = $this->challenge(self::url('/challenge'));
        $this->post(self::url(change: $change), ['challenge' => $challenge, 'credential' => $this->authenticator->get($challenge)]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testTheOwnerCanRefuse(): void
    {
        $this->post(self::url('/challenge'), []);

        self::assertSame(self::CALLBACK . '?error=access_denied&state=st%26te&iss=https%3A%2F%2Fanalytics.example.com', $this->json()['deniedUrl']);
    }

    /** @param array<string, string> $change */
    #[DataProvider('refusedExchanges')]
    public function testACodeIsUselessToSomebodyElse(array $change, string $error): void
    {
        $this->setUpPasskey();

        $this->exchange($change + self::codeGrant($this->allow()));

        self::assertResponseStatusCodeSame(400);
        self::assertSame(['error' => $error], $this->json());
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function refusedExchanges(): iterable
    {
        yield 'another verifier' => [['code_verifier' => str_repeat('a', 43)], 'invalid_grant'];
        yield 'no verifier' => [['code_verifier' => ''], 'invalid_grant'];
        yield 'another callback' => [['redirect_uri' => 'https://example.com/callback'], 'invalid_grant'];
        yield 'another client' => [['client_id' => 'https://example.com/client'], 'invalid_client'];
        yield 'another server' => [['resource' => self::ORIGIN . '/api/mcp'], 'invalid_target'];
        yield 'another grant' => [['grant_type' => 'client_credentials'], 'unsupported_grant_type'];
    }

    /** It would skip PKCE. */
    public function testACodeIsNotARefreshToken(): void
    {
        $this->setUpPasskey();

        $this->exchange(self::refreshGrant($this->allow()));

        self::assertSame(['error' => 'invalid_grant'], $this->json());
    }

    public function testACodeExpiresAfterAMinute(): void
    {
        $this->setUpPasskey();
        $code = $this->allow();
        self::mockTime('2027-01-02 11:43:10 UTC');

        $this->exchange(self::codeGrant($code));

        self::assertSame(['error' => 'invalid_grant'], $this->json());
    }

    public function testACodeUsedTwiceEndsTheConnection(): void
    {
        $this->setUpPasskey();
        $code = $this->allow();
        $accessToken = $this->tokens(self::codeGrant($code))['access_token'];
        $this->assertOpens(true, $accessToken);

        $this->exchange(self::codeGrant($code));

        self::assertSame(['error' => 'invalid_grant'], $this->json());
        $this->assertOpens(false, $accessToken);
    }

    public function testAnAccessTokenLastsAnHourAndTheConnection30Days(): void
    {
        $first = $this->connect();
        self::mockTime('2027-01-02 12:42:09 UTC');
        $second = $this->tokens(self::refreshGrant($first['refresh_token']));
        // for requests that are on the way
        $this->assertOpens(true, $first['access_token']);
        self::mockTime('2027-01-02 12:42:10 UTC');
        $this->assertOpens(false, $first['access_token']);
        $this->assertOpens(true, $second['access_token']);

        // refreshing does not prolong it
        self::mockTime('2027-02-01 11:42:09 UTC');
        $last = $this->tokens(self::refreshGrant($second['refresh_token']));
        $this->assertOpens(true, $last['access_token']);
        self::mockTime('2027-02-01 11:42:10 UTC');
        $this->assertOpens(false, $last['access_token']);
        $this->exchange(self::refreshGrant($last['refresh_token']));
        self::assertSame(['error' => 'invalid_grant'], $this->json());
    }

    public function testAStolenRefreshTokenEndsTheConnectionWhenBothSidesUseIt(): void
    {
        $claude = $this->connect();
        $thief = $this->tokens(self::refreshGrant($claude['refresh_token']));

        $this->exchange(self::refreshGrant($claude['refresh_token']));

        self::assertSame(['error' => 'invalid_grant'], $this->json());
        $this->assertOpens(false, $thief['access_token']);
        $this->exchange(self::refreshGrant($thief['refresh_token']));
        self::assertSame(['error' => 'invalid_grant'], $this->json());
    }

    public function testANewConnectionEndsTheOldOne(): void
    {
        $old = $this->connect();
        $new = $this->tokens(self::codeGrant($this->allow()));
        $this->assertOpens(false, $old['access_token']);

        // and the old one cannot end the new one
        $this->exchange(self::refreshGrant($old['refresh_token']));
        self::assertSame(['error' => 'invalid_grant'], $this->json());
        $this->assertOpens(true, $new['access_token']);
    }

    public function testTheTableHasNoSecrets(): void
    {
        $this->setUpPasskey();
        $code = $this->allow();
        $beforeExchange = $this->table();
        $tokens = $this->tokens(self::codeGrant($code));
        $stored = $beforeExchange . $this->table();

        self::assertStringContainsString('connectionId', $stored);
        foreach ([$code, $tokens['access_token'], $tokens['refresh_token']] as $secret) {
            self::assertStringNotContainsString(explode('.', $secret)[1], $stored);
        }
    }

    /** @return array{access_token: string, refresh_token: string} */
    private function connect(): array
    {
        $this->setUpPasskey();

        return $this->tokens(self::codeGrant($this->allow()));
    }

    /** @return string the code */
    private function allow(): string
    {
        $challenge = $this->challenge(self::url('/challenge'));
        $this->post(self::url(), ['challenge' => $challenge, 'credential' => $this->authenticator->get($challenge)]);
        self::assertResponseIsSuccessful();
        $url = $this->json()['redirectUrl'];
        self::assertIsString($url);
        self::assertStringStartsWith(self::CALLBACK . '?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame(['st&te', self::ORIGIN], [$query['state'] ?? null, $query['iss'] ?? null]);
        self::assertIsString($query['code'] ?? null);

        return $query['code'];
    }

    /**
     * @param array<string, string> $form
     * @return array{access_token: string, refresh_token: string}
     */
    private function tokens(array $form): array
    {
        $this->exchange($form);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $answer = $this->json();
        self::assertSame(['Bearer', 3600], [$answer['token_type'], $answer['expires_in']]);
        self::assertIsString($answer['access_token']);
        self::assertIsString($answer['refresh_token']);

        return ['access_token' => $answer['access_token'], 'refresh_token' => $answer['refresh_token']];
    }

    /** @param array<string, string> $form */
    private function exchange(array $form): void
    {
        $this->client->request('POST', '/api/oauth/token', $form);
    }

    private function assertOpens(bool $opens, string $accessToken): void
    {
        $this->callMcp($accessToken);
        self::assertResponseStatusCodeSame($opens ? 200 : 401);
    }

    private function callMcp(?string $accessToken, string $path = '/api/mcp/claude'): void
    {
        $this->client->request('POST', $path, server: [
            'HTTP_ACCEPT' => 'application/json, text/event-stream',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_MCP_PROTOCOL_VERSION' => '2025-11-25',
        ] + ($accessToken === null ? [] : ['HTTP_AUTHORIZATION' => 'Bearer ' . $accessToken]), content: '{"jsonrpc":"2.0","id":1,"method":"tools/list","params":{}}');
    }

    private function table(): string
    {
        $items = self::getContainer()->get(DynamoDbClient::class)->scan(['TableName' => self::TABLE])->getItems();

        return print_r(iterator_to_array($items), true);
    }

    /** @return array<string, string> */
    private static function codeGrant(string $code): array
    {
        return [
            'grant_type' => 'authorization_code',
            'client_id' => self::CLIENT_ID,
            'redirect_uri' => self::CALLBACK,
            'code' => $code,
            'code_verifier' => self::VERIFIER,
            'resource' => self::ORIGIN . '/api/mcp/claude',
        ];
    }

    /** @return array<string, string> */
    private static function refreshGrant(string $refreshToken): array
    {
        return ['grant_type' => 'refresh_token', 'client_id' => self::CLIENT_ID, 'refresh_token' => $refreshToken];
    }

    /** @param array<string, string> $change */
    private static function url(string $path = '', array $change = []): string
    {
        return '/api/oauth/authorization' . $path . '?' . http_build_query($change + [
            'response_type' => 'code',
            'client_id' => self::CLIENT_ID,
            'redirect_uri' => self::CALLBACK,
            'code_challenge' => self::CODE_CHALLENGE,
            'code_challenge_method' => 'S256',
            'state' => 'st&te',
            'resource' => self::ORIGIN . '/api/mcp/claude',
        ]);
    }
}
