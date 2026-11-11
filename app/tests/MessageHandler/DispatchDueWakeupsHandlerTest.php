<?php

namespace App\Tests\MessageHandler;

use App\Entity\Agent;
use App\Entity\AgentStatus;
use App\Entity\Company;
use App\Entity\Conversation;
use App\Entity\ConversationStatus;
use App\Entity\MessageRole;
use App\Entity\Wakeup;
use App\Entity\WakeupStatus;
use App\Message\DispatchDueWakeups;
use App\Message\RunConversationTurn;
use App\MessageHandler\DispatchDueWakeupsHandler;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class DispatchDueWakeupsHandlerTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private DispatchDueWakeupsHandler $handler;
    private Agent $agent;
    private Conversation $conversation;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $company = (new Company())->setName('Acme');
        $this->agent = (new Agent($company))->setName('Writer')->setTitle('Copywriter')->setResponsibilities('Writes')->setAdapter('symfony_ai');
        $this->conversation = new Conversation($this->agent, 'Chat');
        $this->em->persist($company);
        $this->em->persist($this->agent);
        $this->em->persist($this->conversation);
        $this->em->flush();

        $this->handler = $container->get(DispatchDueWakeupsHandler::class);
    }

    public function testDueWakeupIsDeliveredToItsConversation(): void
    {
        $wakeup = $this->wakeup('-1 minute', 'Check the build', $this->conversation);

        ($this->handler)(new DispatchDueWakeups());

        $this->em->refresh($wakeup);
        $this->em->refresh($this->conversation);
        self::assertSame(WakeupStatus::Fired, $wakeup->getStatus());
        self::assertNotNull($wakeup->getFiredAt());
        self::assertSame(ConversationStatus::Working, $this->conversation->getStatus());
        $last = $this->conversation->getMessages()->last();
        self::assertSame(MessageRole::User, $last->getRole());
        self::assertStringContainsString('Scheduled wake-up (set ', $last->getContent());
        self::assertStringContainsString('Check the build', $last->getContent());
        self::assertSame([$this->conversation->getId()], $this->queuedConversationIds());
    }

    public function testFutureWakeupIsLeftAlone(): void
    {
        $wakeup = $this->wakeup('+1 hour', 'Later', $this->conversation);

        ($this->handler)(new DispatchDueWakeups());

        $this->em->refresh($wakeup);
        self::assertSame(WakeupStatus::Pending, $wakeup->getStatus());
        self::assertSame([], $this->queuedConversationIds());
    }

    public function testSecondTickDoesNotFireItAgain(): void
    {
        $this->wakeup('-1 minute', 'Once', $this->conversation);

        ($this->handler)(new DispatchDueWakeups());
        ($this->handler)(new DispatchDueWakeups());

        self::assertCount(1, $this->queuedConversationIds());
        $this->em->refresh($this->conversation);
        self::assertCount(1, $this->conversation->getMessages());
    }

    public function testBusyConversationKeepsItPendingAndCountsTheAttempt(): void
    {
        $this->busy();
        $wakeup = $this->wakeup('-1 minute', 'Busy', $this->conversation);

        ($this->handler)(new DispatchDueWakeups());

        $this->em->refresh($wakeup);
        self::assertSame(WakeupStatus::Pending, $wakeup->getStatus());
        self::assertSame(1, $wakeup->getAttempts());
        self::assertNull($wakeup->getFiredAt());
        self::assertSame([], $this->queuedConversationIds());
    }

    public function testDeliveredOnceTheConversationFreesUp(): void
    {
        $this->busy();
        $wakeup = $this->wakeup('-1 minute', 'Busy', $this->conversation);
        ($this->handler)(new DispatchDueWakeups());

        $this->em->createQuery('UPDATE '.Conversation::class.' c SET c.status = :idle')->setParameter('idle', ConversationStatus::Idle)->execute();
        ($this->handler)(new DispatchDueWakeups());

        $this->em->refresh($wakeup);
        self::assertSame(WakeupStatus::Fired, $wakeup->getStatus());
        self::assertCount(1, $this->queuedConversationIds());
    }

    public function testGivesUpAfterTheRetryLimitAndTellsTheConversation(): void
    {
        $this->busy();
        $wakeup = $this->wakeup('-1 minute', 'Never fits', $this->conversation);

        for ($i = 0; $i < DispatchDueWakeupsHandler::MAX_ATTEMPTS; ++$i) {
            ($this->handler)(new DispatchDueWakeups());
        }

        $this->em->refresh($wakeup);
        $this->em->refresh($this->conversation);
        self::assertSame(WakeupStatus::Failed, $wakeup->getStatus());
        $last = $this->conversation->getMessages()->last();
        self::assertSame(MessageRole::Notice, $last->getRole());
        self::assertStringContainsString('Never fits', $last->getContent());

        ($this->handler)(new DispatchDueWakeups());
        self::assertSame(WakeupStatus::Failed, $wakeup->getStatus(), 'a failed wake-up is not retried');
    }

    public function testInactiveAgentsWakeupIsCancelled(): void
    {
        $wakeup = $this->wakeup('-1 minute', 'Paused', $this->conversation);
        $this->agent->setStatus(AgentStatus::Paused);
        $this->em->flush();

        ($this->handler)(new DispatchDueWakeups());

        $this->em->refresh($wakeup);
        self::assertSame(WakeupStatus::Cancelled, $wakeup->getStatus());
        self::assertSame([], $this->queuedConversationIds());
    }

    public function testWakeupWithoutConversationStartsANewOne(): void
    {
        $wakeup = $this->wakeup('-1 minute', 'Morning round', null);

        ($this->handler)(new DispatchDueWakeups());

        $this->em->refresh($wakeup);
        self::assertSame(WakeupStatus::Fired, $wakeup->getStatus());
        $conversations = $this->em->getRepository(Conversation::class)->findBy([], ['id' => 'DESC']);
        self::assertCount(2, $conversations);
        self::assertStringStartsWith('Wake-up: Morning round', $conversations[0]->getTitle());
        self::assertSame([$conversations[0]->getId()], $this->queuedConversationIds());
    }

    public function testOneBrokenWakeupDoesNotBlockTheOthers(): void
    {
        $broken = $this->wakeup('-2 minutes', 'Broken', $this->conversation);
        $this->em->getConnection()->executeStatement('UPDATE wakeup SET conversation_id = 9999 WHERE id = ?', [$broken->getId()]);
        $fine = $this->wakeup('-1 minute', 'Fine', null);
        $this->em->clear();

        ($this->handler)(new DispatchDueWakeups());

        $statuses = array_map(static fn (Wakeup $w) => $w->getStatus(), $this->em->getRepository(Wakeup::class)->findBy([], ['id' => 'ASC']));
        self::assertContains(WakeupStatus::Fired, $statuses);
        self::assertSame(WakeupStatus::Fired, $this->em->getRepository(Wakeup::class)->find($fine->getId())->getStatus());
    }

    private function wakeup(string $when, string $message, ?Conversation $conversation): Wakeup
    {
        $wakeup = new Wakeup($this->agent, new \DateTimeImmutable($when, new \DateTimeZone('UTC')), $message, $conversation);
        $this->em->persist($wakeup);
        $this->em->flush();

        return $wakeup;
    }

    private function busy(): void
    {
        $this->em->createQuery('UPDATE '.Conversation::class.' c SET c.status = :working')->setParameter('working', ConversationStatus::Working)->execute();
    }

    /** @return list<int> */
    private function queuedConversationIds(): array
    {
        /** @var InMemoryTransport $transport */
        $transport = static::getContainer()->get('messenger.transport.runs');

        return array_map(static fn ($envelope) => $envelope->getMessage() instanceof RunConversationTurn ? $envelope->getMessage()->conversationId : 0, $transport->getSent());
    }
}
