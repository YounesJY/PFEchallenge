<?php

namespace App\Entity;

use App\Enum\CancelReason;
use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Réservation au niveau de l'Œuvre ; le rang FIFO est calculé, jamais stocké.
 * Voir docs/MODELE.md §8.
 */
#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\Index(name: 'idx_reservation_queue', columns: ['work_id', 'status', 'requested_at'])]
#[ORM\Index(name: 'idx_reservation_member_status', columns: ['member_id', 'status'])]
#[ORM\Index(name: 'idx_reservation_holds_until', columns: ['holds_until'])]
class Reservation
{
    /** Durée de mise de côté, en jours. */
    public const HOLD_DAYS = 3;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Member::class, inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Member $member = null;

    #[ORM\ManyToOne(targetEntity: Work::class, inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Work $work = null;

    #[ORM\ManyToOne(targetEntity: Site::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'Le site de retrait est obligatoire.')]
    private ?Site $pickupSite = null;

    #[ORM\ManyToOne(targetEntity: Edition::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Edition $preferredEdition = null;

    #[ORM\ManyToOne(targetEntity: Copy::class, inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Copy $copy = null;

    #[ORM\Column(length: 16, enumType: ReservationStatus::class)]
    private ReservationStatus $status = ReservationStatus::PENDING;

    #[ORM\Column]
    private \DateTimeImmutable $requestedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readyAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $holdsUntil = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $notifiedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $fulfilledAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(length: 16, nullable: true, enumType: CancelReason::class)]
    private ?CancelReason $cancelReason = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\OneToOne(targetEntity: Loan::class, mappedBy: 'reservation')]
    private ?Loan $loan = null;

    public function __construct()
    {
        $this->requestedAt = new \DateTimeImmutable();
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

    public function getWork(): ?Work
    {
        return $this->work;
    }

    public function setWork(?Work $work): static
    {
        $this->work = $work;

        return $this;
    }

    public function getPickupSite(): ?Site
    {
        return $this->pickupSite;
    }

    public function setPickupSite(?Site $pickupSite): static
    {
        $this->pickupSite = $pickupSite;

        return $this;
    }

    public function getPreferredEdition(): ?Edition
    {
        return $this->preferredEdition;
    }

    public function setPreferredEdition(?Edition $preferredEdition): static
    {
        $this->preferredEdition = $preferredEdition;

        return $this;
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

    public function getStatus(): ReservationStatus
    {
        return $this->status;
    }

    public function setStatus(ReservationStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getRequestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function setRequestedAt(\DateTimeImmutable $requestedAt): static
    {
        $this->requestedAt = $requestedAt;

        return $this;
    }

    public function getReadyAt(): ?\DateTimeImmutable
    {
        return $this->readyAt;
    }

    public function setReadyAt(?\DateTimeImmutable $readyAt): static
    {
        $this->readyAt = $readyAt;

        return $this;
    }

    public function getHoldsUntil(): ?\DateTimeImmutable
    {
        return $this->holdsUntil;
    }

    public function setHoldsUntil(?\DateTimeImmutable $holdsUntil): static
    {
        $this->holdsUntil = $holdsUntil;

        return $this;
    }

    public function getNotifiedAt(): ?\DateTimeImmutable
    {
        return $this->notifiedAt;
    }

    public function setNotifiedAt(?\DateTimeImmutable $notifiedAt): static
    {
        $this->notifiedAt = $notifiedAt;

        return $this;
    }

    public function getFulfilledAt(): ?\DateTimeImmutable
    {
        return $this->fulfilledAt;
    }

    public function setFulfilledAt(?\DateTimeImmutable $fulfilledAt): static
    {
        $this->fulfilledAt = $fulfilledAt;

        return $this;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function setCancelledAt(?\DateTimeImmutable $cancelledAt): static
    {
        $this->cancelledAt = $cancelledAt;

        return $this;
    }

    public function getCancelReason(): ?CancelReason
    {
        return $this->cancelReason;
    }

    public function setCancelReason(?CancelReason $cancelReason): static
    {
        $this->cancelReason = $cancelReason;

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

    public function getLoan(): ?Loan
    {
        return $this->loan;
    }

    public function isHoldExpiredAt(\DateTimeImmutable $now): bool
    {
        return ReservationStatus::READY === $this->status
            && null !== $this->holdsUntil
            && $this->holdsUntil < $now;
    }

    public function isActive(): bool
    {
        return \in_array($this->status, [ReservationStatus::PENDING, ReservationStatus::READY], true);
    }

    public function __toString(): string
    {
        return sprintf('Réservation #%s — %s', $this->id ?? '?', $this->work?->getTitle() ?? '?');
    }
}
