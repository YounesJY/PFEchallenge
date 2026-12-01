<?php

namespace App\Entity;

use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use App\Repository\PenaltyRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Pénalité à effet de suspension ; le montant est informatif (aucun encaissement).
 */
#[ORM\Entity(repositoryClass: PenaltyRepository::class)]
#[ORM\Table(name: 'penalty')]
#[ORM\UniqueConstraint(name: 'uniq_penalty_loan_type', columns: ['loan_id', 'type'])]
#[ORM\Index(name: 'idx_penalty_member_status', columns: ['member_id', 'status'])]
#[ORM\Index(name: 'idx_penalty_ends_at', columns: ['ends_at'])]
#[UniqueEntity(
    fields: ['loan', 'type'],
    message: 'Une pénalité de ce type existe déjà pour ce prêt.',
    ignoreNull: true
)]
class Penalty
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Member::class, inversedBy: 'penalties')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Member $member = null;

    #[ORM\ManyToOne(targetEntity: Loan::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Loan $loan = null;

    #[ORM\Column(length: 24, enumType: PenaltyType::class)]
    private PenaltyType $type = PenaltyType::LATE_RETURN;

    #[ORM\Column(type: 'smallint')]
    #[Assert\PositiveOrZero]
    private int $suspensionDays = 0;

    #[ORM\Column(type: 'decimal', precision: 8, scale: 2)]
    #[Assert\PositiveOrZero]
    private string $amount = '0.00';

    #[ORM\Column]
    private \DateTimeImmutable $startsAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $endsAt = null;

    #[ORM\Column(length: 16, enumType: PenaltyStatus::class)]
    private PenaltyStatus $status = PenaltyStatus::ACTIVE;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $reason = null;

    public function __construct()
    {
        $this->startsAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMember(): ?Member
    {
        return $this->member;
    }

    public function setMember(?Member $member): static
    {
        $this->member = $member;

        return $this;
    }

    public function getLoan(): ?Loan
    {
        return $this->loan;
    }

    public function setLoan(?Loan $loan): static
    {
        $this->loan = $loan;

        return $this;
    }

    public function getType(): PenaltyType
    {
        return $this->type;
    }

    public function setType(PenaltyType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getSuspensionDays(): int
    {
        return $this->suspensionDays;
    }

    public function setSuspensionDays(int $suspensionDays): static
    {
        $this->suspensionDays = $suspensionDays;

        return $this;
    }

    public function getAmount(): string
    {
        return $this->amount;
    }

    public function setAmount(string $amount): static
    {
        $this->amount = $amount;

        return $this;
    }

    public function getStartsAt(): \DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function setStartsAt(\DateTimeImmutable $startsAt): static
    {
        $this->startsAt = $startsAt;

        return $this;
    }

    public function getEndsAt(): ?\DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function setEndsAt(?\DateTimeImmutable $endsAt): static
    {
        $this->endsAt = $endsAt;

        return $this;
    }

    public function getStatus(): PenaltyStatus
    {
        return $this->status;
    }

    public function setStatus(PenaltyStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function setReason(?string $reason): static
    {
        $this->reason = $reason;

        return $this;
    }

    public function isActiveAt(\DateTimeImmutable $now): bool
    {
        if (PenaltyStatus::ACTIVE !== $this->status) {
            return false;
        }

        return null === $this->endsAt || $this->endsAt > $now;
    }

    public function __toString(): string
    {
        return sprintf('%s — %d jour(s)', $this->type->value, $this->suspensionDays);
    }
}
