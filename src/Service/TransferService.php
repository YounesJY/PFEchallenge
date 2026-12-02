<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use App\Repository\LoanRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Circulation des exemplaires entre les deux sites du réseau.
 *
 * Un exemplaire n'est jamais « dupliqué » : il change de site à la réception
 * du transfert, ce qui garde l'invariant « une cote = un site ».
 */
final class TransferService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoanRepository $loans,
    ) {
    }

    public function request(
        Copy $copy,
        Site $toSite,
        TransferReason $reason = TransferReason::REBALANCING,
        ?Reservation $reservation = null,
        ?Member $requestedBy = null,
        ?\DateTimeImmutable $now = null,
    ): Transfer {
        $now ??= new \DateTimeImmutable();

        return $this->entityManager->wrapInTransaction(function () use ($copy, $toSite, $reason, $reservation, $requestedBy, $now): Transfer {
            $fromSite = $copy->getSite();
            if (null === $fromSite) {
                throw new DomainRuleException('Cet exemplaire n’est rattaché à aucun site.');
            }

            if ($fromSite === $toSite) {
                throw new DomainRuleException('L’exemplaire est déjà sur le site de destination.');
            }

            if (CopyStatus::IN_TRANSIT === $copy->getStatus()) {
                throw new DomainRuleException('Cet exemplaire est déjà en transfert.');
            }

            if (CopyStatus::LOANED === $copy->getStatus()) {
                throw new DomainRuleException('Un exemplaire emprunté ne peut pas être transféré.');
            }

            if ([] !== $this->findOpenForCopy($copy)) {
                throw new DomainRuleException('Un transfert est déjà ouvert pour cet exemplaire.');
            }

            $transfer = (new Transfer())
                ->setCopy($copy)
                ->setFromSite($fromSite)
                ->setToSite($toSite)
                ->setReason($reason)
                ->setStatus(TransferStatus::REQUESTED)
                ->setReservation($reservation)
                ->setRequestedByMember($requestedBy)
                ->setRequestedAt($now);

            // La copie est réservée au transfert : elle ne peut plus être
            // prêtée entre la demande et l'expédition.
            $copy->setStatus(CopyStatus::ALLOCATED);

            $this->entityManager->persist($transfer);

            return $transfer;
        });
    }

    public function ship(Transfer $transfer): Transfer
    {
        return $this->entityManager->wrapInTransaction(function () use ($transfer): Transfer {
            if (TransferStatus::REQUESTED !== $transfer->getStatus()) {
                throw new DomainRuleException('Seul un transfert demandé peut être expédié.');
            }

            $copy = $transfer->getCopy() ?? throw new DomainRuleException('Transfert sans exemplaire.');
            if (CopyStatus::ALLOCATED !== $copy->getStatus()) {
                throw new DomainRuleException('Cet exemplaire n’est pas réservé à ce transfert.');
            }

            if (null !== $this->loans->findActiveForCopy($copy)) {
                throw new DomainRuleException('Un exemplaire emprunté ne peut pas être expédié.');
            }

            $transfer->setStatus(TransferStatus::IN_TRANSIT);
            $copy->setStatus(CopyStatus::IN_TRANSIT);

            return $transfer;
        });
    }

    public function receive(Transfer $transfer, ?\DateTimeImmutable $now = null): Transfer
    {
        $now ??= new \DateTimeImmutable();

        return $this->entityManager->wrapInTransaction(function () use ($transfer, $now): Transfer {
            if (TransferStatus::IN_TRANSIT !== $transfer->getStatus()) {
                throw new DomainRuleException('Seul un transfert en cours peut être réceptionné.');
            }

            $copy = $transfer->getCopy() ?? throw new DomainRuleException('Transfert sans exemplaire.');
            $toSite = $transfer->getToSite() ?? throw new DomainRuleException('Transfert sans site de destination.');

            $copy->setSite($toSite);
            $copy->setStatus(CopyStatus::AVAILABLE);
            $transfer->setStatus(TransferStatus::RECEIVED)->setReceivedAt($now);

            $reservation = $transfer->getReservation();
            if (null !== $reservation && ReservationStatus::PENDING === $reservation->getStatus()) {
                $reservation
                    ->setStatus(ReservationStatus::READY)
                    ->setCopy($copy)
                    ->setReadyAt($now)
                    ->setHoldsUntil($now->modify(sprintf('+%d days', Reservation::HOLD_DAYS)))
                    ->setNotifiedAt($now);
                $copy->setStatus(CopyStatus::ON_HOLD);
            }

            return $transfer;
        });
    }

    public function cancel(Transfer $transfer, ?\DateTimeImmutable $now = null): Transfer
    {
        $now ??= new \DateTimeImmutable();

        return $this->entityManager->wrapInTransaction(function () use ($transfer, $now): Transfer {
            if (\in_array($transfer->getStatus(), [TransferStatus::RECEIVED, TransferStatus::CANCELLED], true)) {
                throw new DomainRuleException('Ce transfert est déjà terminé.');
            }

            $copy = $transfer->getCopy();
            if (null !== $copy && \in_array($copy->getStatus(), [CopyStatus::ALLOCATED, CopyStatus::IN_TRANSIT], true)) {
                $copy->setStatus(CopyStatus::AVAILABLE);
            }

            $transfer->setStatus(TransferStatus::CANCELLED)->setCancelledAt($now);

            return $transfer;
        });
    }

    /** @return list<Transfer> */
    public function findOpenForCopy(Copy $copy): array
    {
        /** @var list<Transfer> $transfers */
        $transfers = $this->entityManager->getRepository(Transfer::class)
            ->createQueryBuilder('t')
            ->where('t.copy = :copy')
            ->andWhere('t.status IN (:statuses)')
            ->setParameter('copy', $copy)
            ->setParameter('statuses', [TransferStatus::REQUESTED->value, TransferStatus::IN_TRANSIT->value])
            ->getQuery()
            ->getResult();

        return $transfers;
    }
}
