<?php

namespace App\Repository;

use App\Entity\Loan;
use App\Enum\LoanStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Loan>
 */
class LoanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Loan::class);
    }

    /** @return list<array{site: string, count: int}> */
    public function countActiveBySite(): array
    {
        /** @var list<array{site: string, count: int}> $rows */
        $rows = $this->createQueryBuilder('l')
            ->select('s.name AS site', 'COUNT(l.id) AS count')
            ->join('l.site', 's')
            ->where('l.status = :status')
            ->setParameter('status', LoanStatus::ACTIVE->value)
            ->groupBy('s.id')
            ->orderBy('s.name', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_map(
            static fn (array $row): array => ['site' => (string) $row['site'], 'count' => (int) $row['count']],
            $rows
        );
    }

    /** @return list<Loan> */
    public function findOverdue(int $limit = 10): array
    {
        /** @var list<Loan> $loans */
        $loans = $this->createQueryBuilder('l')
            ->where('l.status = :status')
            ->andWhere('l.dueAt < :now')
            ->setParameter('status', LoanStatus::ACTIVE->value)
            ->setParameter('now', new \DateTimeImmutable())
            ->orderBy('l.dueAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $loans;
    }
}
