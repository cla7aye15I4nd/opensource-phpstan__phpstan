<?php declare(strict_types = 1);

namespace App\Tests\Integration;

use App\Access\SessionCookie;
use App\Access\TokenPurpose;
use App\Access\TokenStorage;
use App\Tests\Authenticator;
use App\Tests\LocalTable;
use AsyncAws\DynamoDb\DynamoDbClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** Needs DynamoDB Local, see CLAUDE.md. Starts with an empty table. */
abstract class ApiTestCase extends WebTestCase
{
    use ClockSensitiveTrait;

    protected const string TABLE = 'analytics-test';

    protected const string SETUP_CODE = 'test-setup-code';

    protected KernelBrowser $client;

    protected Authenticator $authenticator;

    protected function setUp(): void
    {
        self::mockTime('2027-01-02 11:42:10 UTC');
        $this->client = self::createClient(server: ['HTTPS' => 'on']);
        LocalTable::recreate(self::getContainer()->get(DynamoDbClient::class), self::TABLE);
        $this->authenticator = new Authenticator();
    }

    protected function signIn(): void
    {
        $session = self::getContainer()->get(TokenStorage::class)->issue(TokenPurpose::Session);
        $this->client->getCookieJar()->set(new Cookie(SessionCookie::NAME, $session->secret, domain: 'localhost', secure: true));
    }

    protected function setUpPasskey(): void
    {
        $challenge = $this->challenge('/api/passkey/challenge', ['setupCode' => self::SETUP_CODE]);
        $this->post('/api/passkey', ['challenge' => $challenge, 'credential' => $this->authenticator->create($challenge)]);
        self::assertResponseStatusCodeSame(204);
    }

    /** @param array<string, string> $payload */
    protected function challenge(string $path, array $payload = []): string
    {
        $this->post($path, $payload);
        self::assertResponseIsSuccessful();
        $challenge = $this->json()['challenge'] ?? null;
        self::assertIsString($challenge);

        return $challenge;
    }

    /** @param array<string, string> $payload */
    protected function post(string $path, array $payload): void
    {
        $this->client->jsonRequest('POST', $path, $payload);
    }

    /** @return array<mixed> */
    protected function json(): array
    {
        return (array) json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
