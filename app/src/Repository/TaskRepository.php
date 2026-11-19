<?php

namespace App\Repository;

use App\Entity\Company;
use App\Entity\Task;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Task>
 */
class TaskRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Task::class);
    }

    /**
     * The company's tasks that changed (or were created) since the given moment, most recent first.
     *
     * @return list<Task>
     */
    public function findRecentlyUpdated(Company $company, \DateTimeImmutable $since, int $limit): array
    {
        return $this->createQueryBuilder('t')
            ->addSelect('p', 'a', 'COALESCE(t.updatedAt, t.createdAt) AS HIDDEN changed')
            ->join('t.project', 'p')
            ->leftJoin('t.assignee', 'a')
            ->where('p.company = :company')
            ->andWhere('COALESCE(t.updatedAt, t.createdAt) >= :since')
            ->setParameter('company', $company)
            ->setParameter('since', $since)
            ->orderBy('changed', 'DESC')
            ->addOrderBy('t.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
