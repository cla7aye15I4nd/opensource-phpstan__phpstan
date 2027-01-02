<?php declare(strict_types = 1);

namespace App\OAuth;

use App\Access\Token;
use App\Access\TokenPurpose;
use App\Access\TokenStorage;
use AsyncAws\DynamoDb\DynamoDbClient;
use AsyncAws\DynamoDb\Exception\ConditionalCheckFailedException;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The access that the owner gave to claude.ai. There is at most one connection: a new approval ends the previous one.
 *
 * Codes, refresh tokens and access tokens are "<connection id>.<secret>", and the table has only their hashes. A code and
 * a refresh token work once. When one comes again, somebody else may have a copy, so the connection ends and Claude needs
 * the passkey again (RFC 9700, 4.14.2).
 */
final readonly class ConnectionStorage
{
    private const array KEY = ['id' => ['S' => 'claude']];

    public function __construct(
        private DynamoDbClient $dynamoDb,
        #[Autowire(env: 'ACCESS_TABLE')]
        private string $table,
        private TokenStorage $tokens,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The connection lasts only a minute until redeem() prolongs it.
     *
     * @return string the authorization code
     */
    public function open(string $codeChallenge): string
    {
        $connectionId = self::random();
        $code = $connectionId . '.' . self::random();
        $this->dynamoDb->putItem([
            'TableName' => $this->table,
            'Item' => [
                ...self::KEY,
                'connectionId' => ['S' => $connectionId],
                'credential' => ['S' => Token::hash($code)],
                'codeChallenge' => ['S' => $codeChallenge],
                'expiresAt' => $this->time('+1 minute'),
            ],
        ])->resolve();

        return $code;
    }

    /** Null when the code or its verifier is not valid. */
    public function redeem(#[SensitiveParameter] string $code, #[SensitiveParameter] string $codeVerifier): ?Tokens
    {
        // as PKCE encodes it, RFC 7636, 4.2
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        return $this->exchange($code, 'codeChallenge = :codeChallenge', 'SET credential = :next, expiresAt = :expiresAt REMOVE codeChallenge', [
            ':codeChallenge' => ['S' => $codeChallenge],
            // refreshing does not prolong it, so Claude needs the passkey at least once in 30 days
            ':expiresAt' => $this->time('+30 days'),
        ]);
    }

    /** Null when the token is not valid. */
    public function refresh(#[SensitiveParameter] string $refreshToken): ?Tokens
    {
        return $this->exchange($refreshToken, 'attribute_not_exists(codeChallenge)', 'SET credential = :next', []);
    }

    public function accepts(#[SensitiveParameter] string $accessToken): bool
    {
        if (!$this->tokens->isValid(TokenPurpose::AccessToken, $accessToken)) {
            return false;
        }
        $item = $this->dynamoDb->getItem(['TableName' => $this->table, 'Key' => self::KEY, 'ConsistentRead' => true])->getItem();

        return ($item['connectionId'] ?? null)?->getS() === self::connectionId($accessToken)
            && (int) ($item['expiresAt'] ?? null)?->getN() > $this->clock->now()->getTimestamp();
    }

    /**
     * Checks the credential and replaces it in one step, so only one of two requests at the same time passes.
     *
     * @param array<string, array{S: string}|array{N: string}> $values
     */
    private function exchange(string $credential, string $condition, string $update, array $values): ?Tokens
    {
        $connectionId = self::connectionId($credential);
        $refreshToken = $connectionId . '.' . self::random();
        try {
            $this->dynamoDb->updateItem([
                'TableName' => $this->table,
                'Key' => self::KEY,
                'ConditionExpression' => 'credential = :credential AND expiresAt > :now AND ' . $condition,
                'UpdateExpression' => $update,
                'ExpressionAttributeValues' => [
                    ':credential' => ['S' => Token::hash($credential)],
                    ':now' => $this->time('now'),
                    ':next' => ['S' => Token::hash($refreshToken)],
                    ...$values,
                ],
            ])->resolve();
        } catch (ConditionalCheckFailedException) {
            $this->close($connectionId);

            return null;
        }

        return new Tokens($this->tokens->issue(TokenPurpose::AccessToken, $connectionId . '.'), $refreshToken);
    }

    private function close(string $connectionId): void
    {
        try {
            $this->dynamoDb->deleteItem([
                'TableName' => $this->table,
                'Key' => self::KEY,
                'ConditionExpression' => 'connectionId = :connectionId',
                'ExpressionAttributeValues' => [':connectionId' => ['S' => $connectionId]],
            ])->resolve();
        } catch (ConditionalCheckFailedException) {
            // it has already ended
        }
    }

    /** @return array{N: string} */
    private function time(string $modifier): array
    {
        return ['N' => (string) $this->clock->now()->modify($modifier)->getTimestamp()];
    }

    private static function connectionId(string $credential): string
    {
        return explode('.', $credential, 2)[0];
    }

    private static function random(): string
    {
        return bin2hex(random_bytes(32));
    }
}
