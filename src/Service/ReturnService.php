<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Enum\CopyCondition;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\LockMode;

/**
 * Retours : clôture du prêt, pénalité éventuelle, puis affectation FIFO.
 */
final class ReturnService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PenaltyService $penalties,
        private readonly ReservationService $reservations,
    ) {
    }

    /**
     * @param CopyCondition $condition état constaté à la restitution
     *
     * @return array{loan: Loan, lateDays: int, damaged: bool, promoted: ?\App\Entity\Reservation}
     */
    public function giveBack(
        Loan $loan,
        CopyCondition $condition = CopyCondition::GOOD,
        ?\DateTimeImmutable $now = null,
    ): array {
        $now ??= new \DateTimeImmutable();

        return $this->entityManager->wrapInTransaction(function () use ($loan, $condition, $now): array {
            // Un double retour ne doit pas créer deux pénalités.
            $this->entityManager->lock($loan, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($loan);

            if (LoanStatus::ACTIVE !== $loan->getStatus()) {
                throw new DomainRuleException('Ce prêt est déjà clôturé.');
            }

            $copy = $loan->getCopy() ?? throw new DomainRuleException('Prêt sans exemplaire.');
            $lateDays = $loan->getLateDaysAt($now);

            // La pénalité se calcule sur un prêt encore ACTIVE : on la crée
            // avant de clôturer, sinon getLateDaysAt() renvoie 0.
            $this->penalties->registerLateReturn($loan, $now);

            $loan->setStatus(LoanStatus::RETURNED)->setReturnedAt($now);

            $damaged = CopyCondition::POOR === $condition;
            if ($damaged) {
                $copy->setCondition($condition)->setStatus(CopyStatus::DAMAGED);
                $this->penalties->registerDamagedCopy($copy, $loan->getMember(), $loan, $now);
            } else {
                $copy->setCondition($condition)->setStatus(CopyStatus::AVAILABLE);
            }

            $promoted = null;
            if (!$damaged) {
                $promoted = $this->reservations->promoteNext(
                    $copy->getEdition()?->getWork(),
                    $copy,
                    $now
                );
            }

            return [
                'loan' => $loan,
                'lateDays' => $lateDays,
                'damaged' => $damaged,
                'promoted' => $promoted,
            ];
        });
    }
}
