<?php

namespace App\Repository;

use App\Entity\Company;
use App\Entity\Connection;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Connection>
 */
class ConnectionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Connection::class);
    }

    /**
     * @return list<Connection>
     */
    public function findByCompany(Company $company): array
    {
        return $this->findBy(['company' => $company], ['name' => 'ASC']);
    }
}
