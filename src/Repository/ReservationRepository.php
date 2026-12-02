<?php

namespace App\Repository;

use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /** @return list<array{status: ReservationStatus, count: int}> */
    public function countGroupedByStatus(): array
    {
        /** @var list<array{status: \App\Enum\ReservationStatus, count: int}> $rows */
        $rows = $this->createQueryBuilder('r')
            ->select('r.status AS status', 'COUNT(r.id) AS count')
            ->groupBy('r.status')
            ->getQuery()
            ->getArrayResult();

        return array_map(
            static fn (array $row): array => ['status' => $row['status'], 'count' => (int) $row['count']],
            $rows
        );
    }

    /**
     * Rang FIFO calculé, jamais stocké (voir docs/MODELE.md §8).
     */
    public function computeQueuePosition(Reservation $reservation): int
    {
        $count = $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.work = :work')
            ->andWhere('r.status = :status')
            ->andWhere('r.requestedAt < :requestedAt OR (r.requestedAt = :requestedAt AND r.id < :id)')
            ->setParameter('work', $reservation->getWork())
            ->setParameter('status', ReservationStatus::PENDING->value)
            ->setParameter('requestedAt', $reservation->getRequestedAt())
            ->setParameter('id', $reservation->getId() ?? 0)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count + 1;
    }
}
