<?php

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Work;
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

    public function countLoanedSince(\DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->where('l.loanedAt >= :since')
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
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

    public function countActiveForMember(Member $member): int
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->where('l.member = :member')
            ->andWhere('l.status = :status')
            ->setParameter('member', $member)
            ->setParameter('status', LoanStatus::ACTIVE->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findActiveForCopy(Copy $copy): ?Loan
    {
        /** @var Loan|null $loan */
        $loan = $this->createQueryBuilder('l')
            ->where('l.copy = :copy')
            ->andWhere('l.status = :status')
            ->setParameter('copy', $copy)
            ->setParameter('status', LoanStatus::ACTIVE->value)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $loan;
    }

    /** @return list<Loan> */
    public function findActiveForMember(Member $member): array
    {
        /** @var list<Loan> $loans */
        $loans = $this->createQueryBuilder('l')
            ->where('l.member = :member')
            ->andWhere('l.status = :status')
            ->setParameter('member', $member)
            ->setParameter('status', LoanStatus::ACTIVE->value)
            ->orderBy('l.dueAt', 'ASC')
            ->getQuery()
            ->getResult();

        return $loans;
    }

    /** @return list<Loan> */
    public function findHistoryForMember(Member $member, int $limit = 25): array
    {
        /** @var list<Loan> $loans */
        $loans = $this->createQueryBuilder('l')
            ->where('l.member = :member')
            ->andWhere('l.status != :active')
            ->setParameter('member', $member)
            ->setParameter('active', LoanStatus::ACTIVE->value)
            ->orderBy('l.returnedAt', 'DESC')
            ->addOrderBy('l.loanedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $loans;
    }

    public function hasActiveForWork(Member $member, Work $work): bool
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->join('l.copy', 'c')
            ->join('c.edition', 'e')
            ->where('l.member = :member')
            ->andWhere('e.work = :work')
            ->andWhere('l.status = :status')
            ->setParameter('member', $member)
            ->setParameter('work', $work)
            ->setParameter('status', LoanStatus::ACTIVE->value)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }
}
