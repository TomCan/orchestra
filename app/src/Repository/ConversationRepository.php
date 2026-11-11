<?php

namespace App\Repository;

use App\Entity\Agent;
use App\Entity\Conversation;
use App\Entity\ConversationMessage;
use App\Entity\ConversationStatus;
use App\Entity\MessageRole;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Conversation>
 */
class ConversationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Conversation::class);
    }

    /**
     * @return list<Conversation>
     */
    public function findByAgent(Agent $agent): array
    {
        return $this->findBy(['agent' => $agent], ['id' => 'DESC']);
    }

    /**
     * Idle conversations whose latest message is from the agent and carries a question block (to be verified by the parser).
     *
     * @return list<Conversation>
     */
    public function findAwaitingAnswerCandidates(): array
    {
        $qb = $this->createQueryBuilder('c');

        return $qb
            ->join('c.messages', 'm')
            ->where('c.status = :idle')
            ->andWhere('m.role = :agent')
            ->andWhere('m.content LIKE :block')
            ->andWhere($qb->expr()->eq('m.id', '(SELECT MAX(l.id) FROM '.ConversationMessage::class.' l WHERE l.conversation = c)'))
            ->setParameter('idle', ConversationStatus::Idle)
            ->setParameter('agent', MessageRole::Agent)
            ->setParameter('block', '%```questions%')
            ->orderBy('c.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Atomically flips Idle or Parked -> Working (a new message to a parked conversation goes out straight away).
     * Returns false when another request got there first, so two quick posts can never queue two concurrent runs for one conversation.
     * The caller refreshes the entity afterwards.
     */
    public function claim(Conversation $conversation): bool
    {
        return $this->flipToWorking($conversation, [ConversationStatus::Idle, ConversationStatus::Parked]);
    }

    /**
     * Atomically flips Parked -> Working, for a retry; with $dueBy only once its resume time has come.
     */
    public function claimParked(Conversation $conversation, ?\DateTimeImmutable $dueBy = null): bool
    {
        return $this->flipToWorking($conversation, [ConversationStatus::Parked], $dueBy);
    }

    /**
     * @return list<Conversation>
     */
    public function findDueForResume(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.status = :parked')
            ->andWhere('c.resumeAt <= :now')
            ->setParameter('parked', ConversationStatus::Parked)
            ->setParameter('now', $now)
            ->orderBy('c.resumeAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<ConversationStatus> $from
     */
    private function flipToWorking(Conversation $conversation, array $from, ?\DateTimeImmutable $dueBy = null): bool
    {
        $qb = $this->createQueryBuilder('c')
            ->update()
            ->set('c.status', ':working')
            ->set('c.resumeAt', 'NULL')
            ->set('c.resumeNote', 'NULL')
            ->where('c.id = :id')
            ->andWhere('c.status IN (:from)')
            ->setParameter('working', ConversationStatus::Working)
            ->setParameter('from', array_map(static fn (ConversationStatus $s) => $s->value, $from))
            ->setParameter('id', $conversation->getId());
        if (null !== $dueBy) {
            $qb->andWhere('c.resumeAt <= :due')->setParameter('due', $dueBy);
        }

        return 1 === $qb->getQuery()->execute();
    }
}
