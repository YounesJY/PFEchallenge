<?php

namespace App\Repository;

use App\Entity\Copy;
use App\Enum\CopyCondition;
use App\Enum\CopyStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Copy>
 */
class CopyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Copy::class);
    }

    /** @return list<Copy> */
    public function findNeedingAttention(int $limit = 5): array
    {
        /** @var list<Copy> $copies */
        $copies = $this->createQueryBuilder('c')
            ->where('c.status IN (:statuses) OR c.condition = :poor')
            ->setParameter('statuses', array_map(static fn (CopyStatus $status): string => $status->value, [CopyStatus::DAMAGED, CopyStatus::LOST]))
            ->setParameter('poor', CopyCondition::POOR->value)
            ->orderBy('c.updatedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $copies;
    }
}
