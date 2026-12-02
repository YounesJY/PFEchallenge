<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Penalty;
use App\Enum\MemberStatus;
use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Pénalités de suspension (voir docs/DECISIONS.md §8).
 *
 * Aucune amende n'est encaissée : `amount` reste informatif, seul
 * `suspensionDays` bloque les emprunts. Le statut de l'adhérent n'est jamais
 * un booléen à maintenir : il est recalculé à partir des pénalités actives.
 */
final class PenaltyService
{
    public const LATE_DAYS_CAP = 30;
    public const LATE_FEE_PER_DAY = 0.15;
    public const DAMAGED_SUSPENSION_DAYS = 7;
    public const DAMAGED_FEE = 15.0;
    public const LOST_SUSPENSION_DAYS = 30;
    public const LOST_FEE = 30.0;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function isSuspendedAt(Member $member, \DateTimeImmutable $now): bool
    {
        foreach ($member->getPenalties() as $penalty) {
            if ($penalty->isActiveAt($now)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Enregistre le retard d'un prêt qui vient d'être rendu.
     */
    public function registerLateReturn(Loan $loan, \DateTimeImmutable $now): ?Penalty
    {
        $lateDays = $loan->getLateDaysAt($now);
        if ($lateDays <= 0) {
            return null;
        }

        $suspension = min(self::LATE_DAYS_CAP, $lateDays);

        return $this->create(
            member: $loan->getMember(),
            type: PenaltyType::LATE_RETURN,
            suspensionDays: $suspension,
            amount: $lateDays * self::LATE_FEE_PER_DAY,
            startsAt: $now,
            loan: $loan,
            reason: sprintf('Retard de %d jour(s) sur le prêt #%d.', $lateDays, (int) $loan->getId()),
        );
    }

    public function registerDamagedCopy(Copy $copy, ?Member $member, ?Loan $loan, \DateTimeImmutable $now): Penalty
    {
        return $this->create(
            member: $member,
            type: PenaltyType::DAMAGED_COPY,
            suspensionDays: self::DAMAGED_SUSPENSION_DAYS,
            amount: self::DAMAGED_FEE,
            startsAt: $now,
            loan: $loan,
            reason: sprintf('Exemplaire %s rendu abîmé.', (string) $copy->getInventoryCode()),
        );
    }

    public function registerLostCopy(Copy $copy, ?Member $member, ?Loan $loan, \DateTimeImmutable $now): Penalty
    {
        $fee = null !== $copy->getAcquisitionPrice() ? (float) $copy->getAcquisitionPrice() : self::LOST_FEE;

        return $this->create(
            member: $member,
            type: PenaltyType::LOST_COPY,
            suspensionDays: self::LOST_SUSPENSION_DAYS,
            amount: $fee,
            startsAt: $now,
            loan: $loan,
            reason: sprintf('Exemplaire %s déclaré perdu.', (string) $copy->getInventoryCode()),
        );
    }

    /**
     * Recalcule le statut de l'adhérent : suspendu tant qu'une pénalité court,
     * expiré si l'abonnement est terminé, actif sinon.
     */
    public function syncMemberStatus(Member $member, \DateTimeImmutable $now, ?Penalty $pending = null): MemberStatus
    {
        $status = match (true) {
            $this->isSuspendedAt($member, $now) => MemberStatus::SUSPENDED,
            $pending?->isActiveAt($now) === true => MemberStatus::SUSPENDED,
            !$member->isSubscriptionValidAt($now) => MemberStatus::EXPIRED,
            default => MemberStatus::ACTIVE,
        };

        $member->setStatus($status);

        return $status;
    }

    private function create(
        ?Member $member,
        PenaltyType $type,
        int $suspensionDays,
        float $amount,
        \DateTimeImmutable $startsAt,
        ?Loan $loan,
        string $reason,
    ): Penalty {
        if (null === $member) {
            throw new DomainRuleException('Une pénalité doit être rattachée à un adhérent.');
        }

        $penalty = (new Penalty())
            ->setMember($member)
            ->setLoan($loan)
            ->setType($type)
            ->setSuspensionDays($suspensionDays)
            ->setAmount(number_format($amount, 2, '.', ''))
            ->setStartsAt($startsAt)
            ->setEndsAt($suspensionDays > 0 ? $startsAt->modify(sprintf('+%d days', $suspensionDays)) : null)
            ->setStatus(PenaltyStatus::ACTIVE)
            ->setReason($reason);

        $this->entityManager->persist($penalty);
        $this->syncMemberStatus($member, $startsAt, $penalty);

        return $penalty;
    }
}
