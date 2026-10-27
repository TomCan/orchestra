<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Stateless, signed bearer tokens that let an external harness call the MCP server as one agent.
 * Format: base64url("<agentId>.<expiresAt>").<hmac>.
 */
final class RunTokenManager
{
    public function __construct(
        #[Autowire('%kernel.secret%')]
        private readonly string $secret,
    ) {
    }

    public function issue(int $agentId, int $ttlSeconds = 3600): string
    {
        $this->assertSecret();
        $payload = rtrim(strtr(base64_encode($agentId.'.'.(time() + $ttlSeconds)), '+/', '-_'), '=');

        return $payload.'.'.hash_hmac('sha256', $payload, $this->secret);
    }

    /**
     * @return int|null the agent id, or null for an invalid or expired token
     */
    public function verify(string $token): ?int
    {
        $this->assertSecret();
        [$payload, $signature] = array_pad(explode('.', $token, 2), 2, '');
        if (!hash_equals(hash_hmac('sha256', $payload, $this->secret), $signature)) {
            return null;
        }

        [$agentId, $expiresAt] = array_pad(explode('.', (string) base64_decode(strtr($payload, '-_', '+/')), 2), 2, '');
        if (!ctype_digit($agentId) || !ctype_digit($expiresAt) || (int) $expiresAt < time()) {
            return null;
        }

        return (int) $agentId;
    }

    private function assertSecret(): void
    {
        if ('' === $this->secret) {
            throw new \LogicException('APP_SECRET must be set (e.g. in .env.local) to issue or verify run tokens.');
        }
    }
}
