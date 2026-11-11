<?php

namespace App\Security;

use App\Repository\AgentRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

final class RunTokenAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private readonly RunTokenManager $tokens,
        private readonly AgentRepository $agents,
    ) {
    }

    public function supports(Request $request): bool
    {
        return true;
    }

    public function authenticate(Request $request): Passport
    {
        $header = (string) $request->headers->get('Authorization');
        $token = str_starts_with($header, 'Bearer ') ? substr($header, 7) : '';
        $claims = '' === $token ? null : $this->tokens->claims($token);
        if (null === $claims || null === $this->agents->find($claims['agent'])) {
            throw new AuthenticationException('Invalid or expired run token.');
        }

        return new SelfValidatingPassport(new UserBadge(
            (string) $claims['agent'],
            static fn (string $id) => new AgentUser((int) $id, $claims['conversation']),
        ));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return new JsonResponse(['error' => 'unauthorized'], Response::HTTP_UNAUTHORIZED);
    }
}
