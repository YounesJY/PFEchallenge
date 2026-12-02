<?php

namespace App\Repository;

use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Work;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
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
        /** @var list<array{status: ReservationStatus, count: int}> $rows */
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

    /**
     * Premier de la file : ordre (requestedAt, id), aucun rang stocké.
     */
    public function findNextPendingForWork(Work $work): ?Reservation
    {
        /** @var Reservation|null $reservation */
        $reservation = $this->createQueryBuilder('r')
            ->where('r.work = :work')
            ->andWhere('r.status = :status')
            // Une réservation dont un transfert est déjà ouvert ne doit pas
            // recevoir un second exemplaire : on passe au suivant dans la file.
            ->andWhere('NOT EXISTS (
                SELECT t.id FROM App\Entity\Transfer t
                WHERE t.reservation = r AND t.status IN (:openTransferStatuses)
            )')
            ->setParameter('work', $work)
            ->setParameter('status', ReservationStatus::PENDING->value)
            ->setParameter('openTransferStatuses', [TransferStatus::REQUESTED->value, TransferStatus::IN_TRANSIT->value])
            ->orderBy('r.requestedAt', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            // Deux retours simultanés ne doivent pas promouvoir la même
            // réservation : la ligne est verrouillée jusqu'au commit.
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();

        return $reservation;
    }

    public function findActiveForMemberAndWork(Member $member, Work $work): ?Reservation
    {
        /** @var Reservation|null $reservation */
        $reservation = $this->createQueryBuilder('r')
            ->where('r.member = :member')
            ->andWhere('r.work = :work')
            ->andWhere('r.status IN (:statuses)')
            ->setParameter('member', $member)
            ->setParameter('work', $work)
            ->setParameter('statuses', [ReservationStatus::PENDING->value, ReservationStatus::READY->value])
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $reservation;
    }

    public function findReadyForMemberAndWork(Member $member, Work $work): ?Reservation
    {
        /** @var Reservation|null $reservation */
        $reservation = $this->createQueryBuilder('r')
            ->where('r.member = :member')
            ->andWhere('r.work = :work')
            ->andWhere('r.status = :status')
            ->setParameter('member', $member)
            ->setParameter('work', $work)
            ->setParameter('status', ReservationStatus::READY->value)
            ->orderBy('r.requestedAt', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $reservation;
    }

    /** @return list<Reservation> */
    public function findActiveForMember(Member $member): array
    {
        /** @var list<Reservation> $reservations */
        $reservations = $this->createQueryBuilder('r')
            ->where('r.member = :member')
            ->andWhere('r.status IN (:statuses)')
            ->setParameter('member', $member)
            ->setParameter('statuses', [ReservationStatus::PENDING->value, ReservationStatus::READY->value])
            ->orderBy('r.requestedAt', 'ASC')
            ->getQuery()
            ->getResult();

        return $reservations;
    }

    /** @return list<Reservation> */
    public function findHistoryForMember(Member $member, int $limit = 25): array
    {
        /** @var list<Reservation> $reservations */
        $reservations = $this->createQueryBuilder('r')
            ->where('r.member = :member')
            ->andWhere('r.status NOT IN (:statuses)')
            ->setParameter('member', $member)
            ->setParameter('statuses', [ReservationStatus::PENDING->value, ReservationStatus::READY->value])
            ->orderBy('r.requestedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $reservations;
    }

    public function countActiveForMember(Member $member): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.member = :member')
            ->andWhere('r.status IN (:statuses)')
            ->setParameter('member', $member)
            ->setParameter('statuses', [ReservationStatus::PENDING->value, ReservationStatus::READY->value])
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function hasPendingOrReadyForWork(Work $work): bool
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.work = :work')
            ->andWhere('r.status IN (:statuses)')
            ->setParameter('work', $work)
            ->setParameter('statuses', [ReservationStatus::PENDING->value, ReservationStatus::READY->value])
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /** @return list<Reservation> */
    public function findExpiredHolds(\DateTimeImmutable $now): array
    {
        /** @var list<Reservation> $reservations */
        $reservations = $this->createQueryBuilder('r')
            ->where('r.status = :status')
            ->andWhere('r.holdsUntil IS NOT NULL')
            ->andWhere('r.holdsUntil < :now')
            ->setParameter('status', ReservationStatus::READY->value)
            ->setParameter('now', $now)
            ->orderBy('r.holdsUntil', 'ASC')
            ->getQuery()
            ->getResult();

        return $reservations;
    }
}
