<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Work;
use App\Enum\CancelReason;
use App\Enum\CopyStatus;
use App\Enum\MemberStatus;
use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\LockMode;

/**
 * Réservations réseau, au niveau de l'œuvre (voir docs/DECISIONS.md §4).
 *
 * Le rang n'est jamais stocké : il se déduit de (requestedAt, id). La mise de
 * côté dure 3 jours et n'est expirée qu'à la lecture (tâche paresseuse), ce qui
 * évite un cron pour un réseau de deux sites.
 */
final class ReservationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReservationRepository $reservations,
        private readonly PenaltyService $penalties,
        private readonly TransferService $transfers,
    ) {
    }

    public function reserve(
        Member $member,
        Work $work,
        Site $pickupSite,
        ?Edition $preferredEdition = null,
        ?\DateTimeImmutable $now = null,
    ): Reservation {
        $now ??= new \DateTimeImmutable();

        return $this->entityManager->wrapInTransaction(function () use ($member, $work, $pickupSite, $preferredEdition, $now): Reservation {
            // Sérialise les réservations d'un même adhérent : le quota et le
            // doublon sur une œuvre sont lus sur un état verrouillé.
            $this->entityManager->lock($member, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($member);

            $plan = $member->getSubscriptionPlan()
                ?? throw new DomainRuleException('Cet adhérent n’a pas de formule d’abonnement.');

            if (!$member->isSubscriptionValidAt($now)) {
                throw new DomainRuleException('L’abonnement de cet adhérent n’est plus valide.');
            }

            if (MemberStatus::SUSPENDED === $member->getStatus() || $this->penalties->isSuspendedAt($member, $now)) {
                throw new DomainRuleException('Cet adhérent est suspendu et ne peut pas réserver.');
            }

            if (null !== $this->reservations->findActiveForMemberAndWork($member, $work)) {
                throw new DomainRuleException('Cet adhérent a déjà une réservation active sur cette œuvre.');
            }

            $active = $this->reservations->countActiveForMember($member);
            if ($active >= $plan->getMaxConcurrentReservations()) {
                throw new DomainRuleException(sprintf(
                    'Quota de réservations atteint (%d pour la formule %s).',
                    $plan->getMaxConcurrentReservations(),
                    (string) $plan->getName()
                ));
            }

            $reservation = (new Reservation())
                ->setMember($member)
                ->setWork($work)
                ->setPickupSite($pickupSite)
                ->setPreferredEdition($preferredEdition)
                ->setStatus(ReservationStatus::PENDING)
                ->setRequestedAt($now);

            $this->entityManager->persist($reservation);

            return $reservation;
        });
    }

    public function cancel(Reservation $reservation, CancelReason $reason = CancelReason::MEMBER, ?\DateTimeImmutable $now = null): Reservation
    {
        $now ??= new \DateTimeImmutable();

        return $this->entityManager->wrapInTransaction(function () use ($reservation, $reason, $now): Reservation {
            if (!$reservation->isActive()) {
                throw new DomainRuleException('Cette réservation n’est plus active.');
            }

            $copy = $reservation->getCopy();
            if (ReservationStatus::READY === $reservation->getStatus() && null !== $copy) {
                $this->release($copy);
                $reservation->setCopy(null);
                $this->promoteNext($reservation->getWork(), $copy, $now);
            }

            $reservation
                ->setStatus(ReservationStatus::CANCELLED)
                ->setCancelledAt($now)
                ->setCancelReason($reason);

            return $reservation;
        });
    }

    /**
     * Expire paresseusement les mises de côté dépassées, puis propose
     * l'exemplaire au suivant dans la file.
     *
     * @return int nombre de réservations expirées
     */
    public function expireHolds(?\DateTimeImmutable $now = null): int
    {
        $now ??= new \DateTimeImmutable();

        return $this->entityManager->wrapInTransaction(function () use ($now): int {
            $expired = 0;

            foreach ($this->reservations->findExpiredHolds($now) as $reservation) {
                $copy = $reservation->getCopy();
                $reservation
                    ->setStatus(ReservationStatus::EXPIRED)
                    ->setCopy(null);

                if (null !== $copy) {
                    $this->release($copy);
                    $this->promoteNext($reservation->getWork(), $copy, $now);
                }

                ++$expired;
            }

            return $expired;
        });
    }

    /**
     * Attribue l'exemplaire rendu au premier de la file, s'il est disponible
     * sur le site de retrait demandé ; sinon un transfert est demandé.
     */
    public function promoteNext(?Work $work, Copy $copy, \DateTimeImmutable $now): ?Reservation
    {
        // Le verrou pessimiste de la file exige une transaction : la méthode
        // reste appelable seule (tests, scripts) comme depuis un retour.
        return $this->entityManager->wrapInTransaction(function () use ($work, $copy, $now): ?Reservation {
            if (null === $work) {
                return null;
            }

            $reservation = $this->reservations->findNextPendingForWork($work);
            if (null === $reservation) {
                return null;
            }

            if ($reservation->getPickupSite() !== $copy->getSite()) {
                $this->transfers->request(
                    $copy,
                    $reservation->getPickupSite() ?? throw new DomainRuleException('Réservation sans site de retrait.'),
                    \App\Enum\TransferReason::RESERVATION_HOLD,
                    $reservation,
                    $reservation->getMember(),
                    $now
                );

                return $reservation;
            }

            $reservation
                ->setStatus(ReservationStatus::READY)
                ->setCopy($copy)
                ->setReadyAt($now)
                ->setHoldsUntil($now->modify(sprintf('+%d days', Reservation::HOLD_DAYS)))
                ->setNotifiedAt($now);

            $copy->setStatus(CopyStatus::ON_HOLD);

            return $reservation;
        });
    }

    public function queuePosition(Reservation $reservation): int
    {
        return $this->reservations->computeQueuePosition($reservation);
    }

    private function release(Copy $copy): void
    {
        if (\in_array($copy->getStatus(), [CopyStatus::ON_HOLD, CopyStatus::IN_TRANSIT], true)) {
            $copy->setStatus(CopyStatus::AVAILABLE);
        }
    }
}
