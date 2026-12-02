<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Site;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Enum\MemberStatus;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\LockMode;

/**
 * Emprunts et prolongations.
 *
 * Les quotas et durées viennent uniquement de `SubscriptionPlan` ; rien n'est
 * dupliqué sur l'adhérent. Chaque opération est transactionnelle.
 */
final class LoanService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoanRepository $loans,
        private readonly ReservationRepository $reservations,
        private readonly PenaltyService $penalties,
    ) {
    }

    public function borrow(Copy $copy, Member $member, ?Site $site = null, ?\DateTimeImmutable $now = null): Loan
    {
        $now ??= new \DateTimeImmutable();
        $site ??= $copy->getSite() ?? throw new DomainRuleException('Cet exemplaire n’est rattaché à aucun site.');

        return $this->entityManager->wrapInTransaction(function () use ($copy, $member, $site, $now): Loan {
            // Verrouille l'adhérent puis l'exemplaire : deux prêts simultanés
            // du même exemplaire, ou deux prêts du même adhérent, passent en
            // série et les gardes ci-dessous lisent l'état à jour.
            $this->entityManager->lock($member, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($member);
            $this->entityManager->lock($copy, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($copy);

            $plan = $member->getSubscriptionPlan()
                ?? throw new DomainRuleException('Cet adhérent n’a pas de formule d’abonnement.');

            if (!$member->isSubscriptionValidAt($now)) {
                throw new DomainRuleException('L’abonnement de cet adhérent n’est plus valide.');
            }

            if (MemberStatus::SUSPENDED === $member->getStatus() || $this->penalties->isSuspendedAt($member, $now)) {
                throw new DomainRuleException('Cet adhérent est suspendu : aucun nouveau prêt possible.');
            }

            $work = $copy->getEdition()?->getWork();
            $ready = null !== $work
                ? $this->reservations->findReadyForMemberAndWork($member, $work)
                : null;
            $heldCopy = $ready?->getCopy();
            $isHeldForMember = null !== $heldCopy
                && $heldCopy === $copy
                && CopyStatus::ON_HOLD === $copy->getStatus();

            if (!$copy->isAvailable() && !$isHeldForMember) {
                throw new DomainRuleException('Cet exemplaire n’est pas disponible au prêt.');
            }

            if (null !== $ready && $copy !== $heldCopy) {
                throw new DomainRuleException(
                    'Cet adhérent a un exemplaire mis de côté pour cette œuvre : utilisez-le pour honorer la réservation.'
                );
            }

            if ($copy->getSite() !== $site) {
                throw new DomainRuleException('L’exemplaire n’est pas sur le site de prêt.');
            }

            if (null !== $this->loans->findActiveForCopy($copy)) {
                throw new DomainRuleException('Cet exemplaire est déjà emprunté.');
            }

            $active = $this->loans->countActiveForMember($member);
            if ($active >= $plan->getMaxConcurrentLoans()) {
                throw new DomainRuleException(sprintf(
                    'Quota de prêts atteint (%d pour la formule %s).',
                    $plan->getMaxConcurrentLoans(),
                    (string) $plan->getName()
                ));
            }

            if (null !== $work && $this->loans->hasActiveForWork($member, $work)) {
                throw new DomainRuleException('Cet adhérent a déjà un exemplaire de cette œuvre.');
            }

            $loan = (new Loan())
                ->setCopy($copy)
                ->setMember($member)
                ->setSite($site)
                ->setLoanedAt($now)
                ->setDueAt($now->modify(sprintf('+%d days', $plan->getLoanDurationDays())))
                ->setStatus(LoanStatus::ACTIVE);

            // La réservation prête est honorée par ce prêt, avec son propre
            // exemplaire : aucun autre exemplaire n'est accepté plus haut.
            if (null !== $ready) {
                $ready
                    ->setStatus(\App\Enum\ReservationStatus::FULFILLED)
                    ->setFulfilledAt($now)
                    ->setCopy($copy);
                $loan->setReservation($ready);
            }

            $copy->setStatus(CopyStatus::LOANED);
            $this->entityManager->persist($loan);

            return $loan;
        });
    }

    public function renew(Loan $loan, ?\DateTimeImmutable $now = null): Loan
    {
        $now ??= new \DateTimeImmutable();

        return $this->entityManager->wrapInTransaction(function () use ($loan, $now): Loan {
            $this->entityManager->lock($loan, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($loan);

            if (LoanStatus::ACTIVE !== $loan->getStatus()) {
                throw new DomainRuleException('Seul un prêt en cours peut être prolongé.');
            }

            if ($loan->isOverdueAt($now)) {
                throw new DomainRuleException('Un prêt en retard ne peut pas être prolongé.');
            }

            $member = $loan->getMember() ?? throw new DomainRuleException('Prêt sans adhérent.');
            $plan = $member->getSubscriptionPlan()
                ?? throw new DomainRuleException('Cet adhérent n’a pas de formule d’abonnement.');

            if ($this->penalties->isSuspendedAt($member, $now)) {
                throw new DomainRuleException('Cet adhérent est suspendu : prolongation refusée.');
            }

            if ($loan->getRenewCount() >= $plan->getMaxRenewals()) {
                throw new DomainRuleException(sprintf(
                    'Nombre maximal de prolongations atteint (%d).',
                    $plan->getMaxRenewals()
                ));
            }

            $work = $loan->getCopy()?->getEdition()?->getWork();
            if (null !== $work && $this->reservations->hasPendingOrReadyForWork($work)) {
                throw new DomainRuleException('Une réservation attend cette œuvre : prolongation refusée.');
            }

            $loan
                ->setDueAt($loan->getDueAt()->modify(sprintf('+%d days', $plan->getRenewalDurationDays())))
                ->setRenewCount($loan->getRenewCount() + 1)
                ->setLastRenewedAt($now);

            return $loan;
        });
    }

    /**
     * Déclare l'exemplaire perdu : le prêt est clôturé et une pénalité de
     * 30 jours est enregistrée.
     */
    public function declareLost(Loan $loan, ?\DateTimeImmutable $now = null): void
    {
        $now ??= new \DateTimeImmutable();

        $this->entityManager->wrapInTransaction(function () use ($loan, $now): void {
            if (LoanStatus::ACTIVE !== $loan->getStatus()) {
                throw new DomainRuleException('Seul un prêt en cours peut être déclaré perdu.');
            }

            $copy = $loan->getCopy() ?? throw new DomainRuleException('Prêt sans exemplaire.');

            $loan->setStatus(LoanStatus::LOST)->setReturnedAt($now);
            $copy->setStatus(CopyStatus::LOST);

            $this->penalties->registerLostCopy($copy, $loan->getMember(), $loan, $now);
        });
    }
}
