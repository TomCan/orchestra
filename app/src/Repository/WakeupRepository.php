<?php

namespace App\Repository;

use App\Entity\Agent;
use App\Entity\Conversation;
use App\Entity\Wakeup;
use App\Entity\WakeupStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Wakeup>
 */
class WakeupRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Wakeup::class);
    }

    /**
     * @return list<Wakeup> pending wake-ups whose time has come, oldest first
     */
    public function due(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('w')
            ->where('w.status = :pending')
            ->andWhere('w.runAt <= :now')
            ->setParameter('pending', WakeupStatus::Pending)
            ->setParameter('now', self::wallClockUtc($now))
            ->orderBy('w.runAt', 'ASC')
            ->addOrderBy('w.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Wakeup>
     */
    public function pendingFor(Agent $agent): array
    {
        return $this->createQueryBuilder('w')
            ->where('w.agent = :agent')
            ->andWhere('w.status = :pending')
            ->setParameter('agent', $agent)
            ->setParameter('pending', WakeupStatus::Pending)
            ->orderBy('w.runAt', 'ASC')
            ->addOrderBy('w.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Wakeup> pending wake-ups delivered to the conversation, soonest first
     */
    public function pendingForConversation(Conversation $conversation): array
    {
        return $this->createQueryBuilder('w')
            ->where('w.conversation = :conversation')
            ->andWhere('w.status = :pending')
            ->setParameter('conversation', $conversation)
            ->setParameter('pending', WakeupStatus::Pending)
            ->orderBy('w.runAt', 'ASC')
            ->addOrderBy('w.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function countPendingFor(Agent $agent): int
    {
        return (int) $this->createQueryBuilder('w')
            ->select('COUNT(w.id)')
            ->where('w.agent = :agent')
            ->andWhere('w.status = :pending')
            ->setParameter('agent', $agent)
            ->setParameter('pending', WakeupStatus::Pending)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Atomically flips Pending -> Fired. Returns false when something else got there first (a cancel, or an overlapping tick),
     * so a wake-up can never be delivered twice. The caller refreshes the entity afterwards.
     */
    public function claim(Wakeup $wakeup): bool
    {
        return $this->flip($wakeup, WakeupStatus::Fired);
    }

    /**
     * Atomically flips Pending -> Cancelled, for the agent's own cancel; false when it is no longer pending.
     */
    public function cancel(Wakeup $wakeup): bool
    {
        return $this->flip($wakeup, WakeupStatus::Cancelled);
    }

    /**
     * Gives up on a wake-up that could not be delivered, whatever state it was in.
     */
    public function markFailed(Wakeup $wakeup): void
    {
        $this->createQueryBuilder('w')
            ->update()
            ->set('w.status', ':failed')
            ->where('w.id = :id')
            ->setParameter('failed', WakeupStatus::Failed)
            ->setParameter('id', $wakeup->getId())
            ->getQuery()
            ->execute();
    }

    private function flip(Wakeup $wakeup, WakeupStatus $to): bool
    {
        $qb = $this->createQueryBuilder('w')
            ->update()
            ->set('w.status', ':to')
            ->where('w.id = :id')
            ->andWhere('w.status = :pending')
            ->setParameter('to', $to)
            ->setParameter('pending', WakeupStatus::Pending)
            ->setParameter('id', $wakeup->getId());
        if (WakeupStatus::Fired === $to) {
            $qb->set('w.firedAt', ':now')->setParameter('now', self::wallClockUtc(new \DateTimeImmutable()));
        }

        return 1 === $qb->getQuery()->execute();
    }

    /** Times are stored as UTC wall-clock, so queries compare against the same representation. */
    private static function wallClockUtc(\DateTimeImmutable $time): \DateTimeImmutable
    {
        return $time->setTimezone(new \DateTimeZone('UTC'));
    }
}
