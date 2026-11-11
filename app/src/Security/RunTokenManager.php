<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Stateless, signed bearer tokens that let an external harness call the MCP server as one agent.
 * Format: base64url("<agentId>.<expiresAt>[.<conversationId>]").<hmac>.
 * The optional conversation id lets tools such as wake-ups know which conversation the run belongs to.
 */
final class RunTokenManager
{
    public function __construct(
        #[Autowire('%kernel.secret%')]
        private readonly string $secret,
    ) {
    }

    public function issue(int $agentId, int $ttlSeconds = 3600, ?int $conversationId = null): string
    {
        $this->assertSecret();
        $raw = $agentId.'.'.(time() + $ttlSeconds).(null !== $conversationId ? '.'.$conversationId : '');
        $payload = rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');

        return $payload.'.'.hash_hmac('sha256', $payload, $this->secret);
    }

    /**
     * @return int|null the agent id, or null for an invalid or expired token
     */
    public function verify(string $token): ?int
    {
        return $this->claims($token)['agent'] ?? null;
    }

    /**
     * @return array{agent: int, conversation: int|null}|null null for an invalid or expired token
     */
    public function claims(string $token): ?array
    {
        $this->assertSecret();
        [$payload, $signature] = array_pad(explode('.', $token, 2), 2, '');
        if (!hash_equals(hash_hmac('sha256', $payload, $this->secret), $signature)) {
            return null;
        }

        [$agentId, $expiresAt, $conversationId] = array_pad(explode('.', (string) base64_decode(strtr($payload, '-_', '+/')), 3), 3, null);
        if (!ctype_digit((string) $agentId) || !ctype_digit((string) $expiresAt) || (int) $expiresAt < time()
            || (null !== $conversationId && !ctype_digit($conversationId))) {
            return null;
        }

        return ['agent' => (int) $agentId, 'conversation' => null !== $conversationId ? (int) $conversationId : null];
    }

    private function assertSecret(): void
    {
        if ('' === $this->secret) {
            throw new \LogicException('APP_SECRET must be set (e.g. in .env.local) to issue or verify run tokens.');
        }
    }
}
