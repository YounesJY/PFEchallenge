<?php

namespace App\Entity;

use App\Enum\LoanStatus;
use App\Repository\LoanRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * OVERDUE n'est pas stocké : un prêt est en retard si status = ACTIVE et dueAt < now.
 */
#[ORM\Entity(repositoryClass: LoanRepository::class)]
#[ORM\Index(name: 'idx_loan_copy_status', columns: ['copy_id', 'status'])]
#[ORM\Index(name: 'idx_loan_member_status', columns: ['member_id', 'status'])]
#[ORM\Index(name: 'idx_loan_due_at', columns: ['due_at'])]
class Loan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Copy::class, inversedBy: 'loans')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Copy $copy = null;

    #[ORM\ManyToOne(targetEntity: Member::class, inversedBy: 'loans')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Member $member = null;

    #[ORM\ManyToOne(targetEntity: Site::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Site $site = null;

    #[ORM\OneToOne(targetEntity: Reservation::class, inversedBy: 'loan')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL', unique: true)]
    private ?Reservation $reservation = null;

    #[ORM\Column]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $loanedAt = null;

    #[ORM\Column]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $dueAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $returnedAt = null;

    #[ORM\Column(type: 'smallint')]
    private int $renewCount = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastRenewedAt = null;

    #[ORM\Column(length: 16, enumType: LoanStatus::class)]
    private LoanStatus $status = LoanStatus::ACTIVE;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCopy(): ?Copy
    {
        return $this->copy;
    }

    public function setCopy(?Copy $copy): static
    {
        $this->copy = $copy;

        return $this;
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

    public function getSite(): ?Site
    {
        return $this->site;
    }

    public function setSite(?Site $site): static
    {
        $this->site = $site;

        return $this;
    }

    public function getReservation(): ?Reservation
    {
        return $this->reservation;
    }

    public function setReservation(?Reservation $reservation): static
    {
        $this->reservation = $reservation;

        return $this;
    }

    public function getLoanedAt(): ?\DateTimeImmutable
    {
        return $this->loanedAt;
    }

    public function setLoanedAt(\DateTimeImmutable $loanedAt): static
    {
        $this->loanedAt = $loanedAt;

        return $this;
    }

    public function getDueAt(): ?\DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function setDueAt(\DateTimeImmutable $dueAt): static
    {
        $this->dueAt = $dueAt;

        return $this;
    }

    public function getReturnedAt(): ?\DateTimeImmutable
    {
        return $this->returnedAt;
    }

    public function setReturnedAt(?\DateTimeImmutable $returnedAt): static
    {
        $this->returnedAt = $returnedAt;

        return $this;
    }

    public function getRenewCount(): int
    {
        return $this->renewCount;
    }

    public function setRenewCount(int $renewCount): static
    {
        $this->renewCount = $renewCount;

        return $this;
    }

    public function getLastRenewedAt(): ?\DateTimeImmutable
    {
        return $this->lastRenewedAt;
    }

    public function setLastRenewedAt(?\DateTimeImmutable $lastRenewedAt): static
    {
        $this->lastRenewedAt = $lastRenewedAt;

        return $this;
    }

    public function getStatus(): LoanStatus
    {
        return $this->status;
    }

    public function setStatus(LoanStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function isOverdueAt(\DateTimeImmutable $now): bool
    {
        return LoanStatus::ACTIVE === $this->status
            && null !== $this->dueAt
            && $this->dueAt < $now;
    }

    public function getLateDaysAt(\DateTimeImmutable $now): int
    {
        if (!$this->isOverdueAt($now)) {
            return 0;
        }

        return (int) $this->dueAt->diff($now)->days;
    }

    public function __toString(): string
    {
        return sprintf('Prêt #%s — %s', $this->id ?? '?', $this->copy?->getInventoryCode() ?? '?');
    }
}
