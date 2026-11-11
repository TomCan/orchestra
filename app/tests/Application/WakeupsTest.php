<?php

namespace App\Tests\Application;

use App\Application\Wakeups;
use App\Entity\Agent;
use App\Entity\Company;
use App\Entity\Conversation;
use App\Entity\Wakeup;
use App\Entity\WakeupStatus;
use App\Repository\ConversationRepository;
use App\Repository\WakeupRepository;
use App\Security\CurrentAgent;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class WakeupsTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Wakeups $wakeups;
    private CurrentAgent $current;
    private Agent $agent;
    private Agent $other;
    private Conversation $conversation;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $company = (new Company())->setName('Acme');
        $this->agent = $this->hire($company, 'Writer');
        $this->other = $this->hire($company, 'Editor');
        $this->conversation = new Conversation($this->agent, 'Chat');
        $this->em->persist($company);
        $this->em->persist($this->conversation);
        $this->em->flush();

        $container = static::getContainer();
        $this->current = $container->get(CurrentAgent::class);
        $this->wakeups = new Wakeups($this->current, $this->em, $container->get(WakeupRepository::class), $container->get(ConversationRepository::class));
    }

    public function testSchedulesForTheCurrentConversationAndNormalisesToUtc(): void
    {
        $at = (new \DateTimeImmutable('+2 hours', new \DateTimeZone('Europe/Brussels')))->format('Y-m-d\TH:i:sP');
        $result = $this->asAgent(fn () => json_decode($this->wakeups->schedule($at, 'Check the build'), true));

        self::assertSame('pending', $result['status']);
        self::assertSame('current', $result['target']);
        self::assertSame($this->conversation->getId(), $result['conversationId']);
        self::assertStringEndsWith('Z', $result['runAt']);
        self::assertEqualsWithDelta(
            (new \DateTimeImmutable($at))->getTimestamp(),
            (new \DateTimeImmutable($result['runAt']))->getTimestamp(),
            1,
        );
    }

    public function testNewTargetNeedsNoConversation(): void
    {
        $result = $this->asAgent(fn () => json_decode($this->wakeups->schedule($this->in('+1 day'), 'Daily check', 'new'), true), conversation: false);

        self::assertSame('new', $result['target']);
        self::assertNull($result['conversationId']);
    }

    public function testCurrentTargetWithoutAConversationIsRefused(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('target "new"');
        $this->asAgent(fn () => $this->wakeups->schedule($this->in('+1 day'), 'x'), conversation: false);
    }

    public function testCannotTargetAnotherAgentsConversation(): void
    {
        $this->expectException(\LogicException::class);
        $this->current->runAs($this->other, fn () => $this->wakeups->schedule($this->in('+1 day'), 'x'), $this->conversation->getId());
    }

    #[DataProvider('badTimes')]
    public function testRejectsBadTimes(string $at, string $messagePart): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($messagePart);
        $this->asAgent(fn () => $this->wakeups->schedule($at, 'x'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function badTimes(): iterable
    {
        yield 'no offset' => ['2099-01-01T09:00:00', 'explicit offset'];
        yield 'natural language' => ['tomorrow at 9', 'explicit offset'];
        yield 'impossible date' => ['2099-02-30T09:00:00Z', 'not a valid date'];
        yield 'in the past' => ['2020-01-01T09:00:00Z', 'in the future'];
        yield 'too far ahead' => [(new \DateTimeImmutable('+2 years'))->format('Y-m-d\TH:i:s\Z'), 'too far ahead'];
    }

    public function testRejectsEmptyAndOverlongMessages(): void
    {
        foreach (['  ', str_repeat('a', Wakeups::MAX_MESSAGE_LENGTH + 1)] as $message) {
            try {
                $this->asAgent(fn () => $this->wakeups->schedule($this->in('+1 day'), $message));
                self::fail('Expected a refusal.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testCapsPendingWakeupsPerAgent(): void
    {
        $this->asAgent(function (): void {
            for ($i = 0; $i < Wakeups::MAX_PENDING; ++$i) {
                $this->wakeups->schedule($this->in('+1 day'), 'n'.$i);
            }
            try {
                $this->wakeups->schedule($this->in('+1 day'), 'one too many');
                self::fail('Expected the cap to apply.');
            } catch (\LogicException $e) {
                self::assertStringContainsString('cancel one', $e->getMessage());
            }
        });

        // Another agent has its own allowance, and cancelled wake-ups stop counting.
        $this->current->runAs($this->other, fn () => $this->wakeups->schedule($this->in('+1 day'), 'fine', 'new'));
        $first = $this->asAgent(fn () => json_decode($this->wakeups->list(), true)[0]['id']);
        $this->asAgent(function () use ($first): void {
            $this->wakeups->cancel($first);
            $this->wakeups->schedule($this->in('+1 day'), 'room again');
        });
    }

    public function testListShowsOnlyOwnPendingWakeupsSoonestFirst(): void
    {
        $this->asAgent(function (): void {
            $this->wakeups->schedule($this->in('+2 days'), 'later');
            $this->wakeups->schedule($this->in('+1 day'), 'sooner');
        });
        $this->current->runAs($this->other, fn () => $this->wakeups->schedule($this->in('+1 day'), 'not mine', 'new'));

        $list = $this->asAgent(fn () => json_decode($this->wakeups->list(), true));

        self::assertSame(['sooner', 'later'], array_column($list, 'message'));
    }

    public function testCancel(): void
    {
        $id = $this->asAgent(fn () => json_decode($this->wakeups->schedule($this->in('+1 day'), 'x'), true)['id']);

        $cancelled = $this->asAgent(fn () => json_decode($this->wakeups->cancel($id), true));
        self::assertSame('cancelled', $cancelled['status']);
        self::assertSame([], $this->asAgent(fn () => json_decode($this->wakeups->list(), true)));

        $this->expectException(\LogicException::class);
        $this->asAgent(fn () => $this->wakeups->cancel($id));
    }

    public function testCannotCancelAnotherAgentsWakeup(): void
    {
        $id = $this->asAgent(fn () => json_decode($this->wakeups->schedule($this->in('+1 day'), 'x'), true)['id']);

        try {
            $this->current->runAs($this->other, fn () => $this->wakeups->cancel($id));
            self::fail('Expected a refusal.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('No wake-up', $e->getMessage());
        }
        self::assertSame(WakeupStatus::Pending, $this->em->getRepository(Wakeup::class)->find($id)->getStatus());
    }

    public function testRepositoryFindsDueWakeupsAndClaimsEachOnce(): void
    {
        $repo = static::getContainer()->get(WakeupRepository::class);
        $past = new Wakeup($this->agent, new \DateTimeImmutable('-1 minute'), 'due', $this->conversation);
        $future = new Wakeup($this->agent, new \DateTimeImmutable('+1 hour'), 'not yet', $this->conversation);
        $this->em->persist($past);
        $this->em->persist($future);
        $this->em->flush();

        self::assertSame([$past], $repo->due(new \DateTimeImmutable()));
        self::assertTrue($repo->claim($past));
        self::assertFalse($repo->claim($past), 'an overlapping tick cannot claim it again');
        self::assertFalse($repo->cancel($past), 'a fired wake-up can no longer be cancelled');
        self::assertSame([], $repo->due(new \DateTimeImmutable()));

        $this->em->refresh($past);
        self::assertSame(WakeupStatus::Fired, $past->getStatus());
        self::assertNotNull($past->getFiredAt());
    }

    public function testDueComparesInUtcWhateverTheDefaultTimezone(): void
    {
        $repo = static::getContainer()->get(WakeupRepository::class);
        $wakeup = new Wakeup($this->agent, new \DateTimeImmutable('+30 minutes'), 'x', $this->conversation);
        $this->em->persist($wakeup);
        $this->em->flush();
        $this->em->clear();

        $zone = date_default_timezone_get();
        try {
            date_default_timezone_set('Pacific/Auckland');
            self::assertSame([], $repo->due(new \DateTimeImmutable()), 'not due 30 minutes early');
            self::assertCount(1, $repo->due(new \DateTimeImmutable('+31 minutes')));
        } finally {
            date_default_timezone_set($zone);
        }
    }

    /** @template T @param \Closure(): T $work @return T */
    private function asAgent(\Closure $work, bool $conversation = true): mixed
    {
        return $this->current->runAs($this->agent, $work, $conversation ? $this->conversation->getId() : null);
    }

    private function in(string $modifier): string
    {
        return (new \DateTimeImmutable($modifier, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
    }

    private function hire(Company $company, string $name): Agent
    {
        $agent = (new Agent($company))->setName($name)->setTitle($name)->setResponsibilities('Works')->setAdapter('symfony_ai');
        $this->em->persist($agent);

        return $agent;
    }
}
