<?php

namespace App\Repository;

use App\Entity\Agent;
use App\Entity\Conversation;
use App\Entity\ConversationStatus;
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
     * Atomically flips Idle -> Working. Returns false when another request got there first,
     * so two quick posts can never queue two concurrent runs for one conversation.
     */
    public function claim(Conversation $conversation): bool
    {
        return 1 === $this->createQueryBuilder('c')
            ->update()
            ->set('c.status', ':working')
            ->where('c.id = :id')
            ->andWhere('c.status = :idle')
            ->setParameter('working', ConversationStatus::Working)
            ->setParameter('idle', ConversationStatus::Idle)
            ->setParameter('id', $conversation->getId())
            ->getQuery()
            ->execute();
    }
}
