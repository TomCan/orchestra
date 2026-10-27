<?php

namespace App\Tests\Security;

use App\Security\RunTokenManager;
use PHPUnit\Framework\TestCase;

final class RunTokenManagerTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $manager = new RunTokenManager('secret');

        self::assertSame(42, $manager->verify($manager->issue(42)));
    }

    public function testRejectsTamperedExpiredAndForeignTokens(): void
    {
        $manager = new RunTokenManager('secret');
        [$payload, $signature] = explode('.', $manager->issue(42));
        $forged = rtrim(strtr(base64_encode('43.'.(time() + 100)), '+/', '-_'), '=');

        self::assertNull($manager->verify($forged.'.'.$signature));
        self::assertNull($manager->verify($manager->issue(42, -10)));
        self::assertNull((new RunTokenManager('other'))->verify($payload.'.'.$signature));
        self::assertNull($manager->verify('garbage'));
        self::assertNull($manager->verify(''));
    }

    public function testRefusesToWorkWithoutSecret(): void
    {
        $this->expectException(\LogicException::class);
        (new RunTokenManager(''))->issue(1);
    }
}
