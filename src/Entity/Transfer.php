<?php

namespace App\Entity;

use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use App\Repository\TransferRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Mouvement d'un exemplaire entre deux sites. Voir docs/MODELE.md §10.
 */
#[ORM\Entity(repositoryClass: TransferRepository::class)]
#[ORM\Index(name: 'idx_transfer_copy_status', columns: ['copy_id', 'status'])]
#[ORM\Index(name: 'idx_transfer_to_site_status', columns: ['to_site_id', 'status'])]
class Transfer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Copy::class, inversedBy: 'transfers')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Copy $copy = null;

    #[ORM\ManyToOne(targetEntity: Site::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Site $fromSite = null;

    #[ORM\ManyToOne(targetEntity: Site::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Site $toSite = null;

    #[ORM\Column(length: 16, enumType: TransferStatus::class)]
    private TransferStatus $status = TransferStatus::REQUESTED;

    #[ORM\Column(length: 24, enumType: TransferReason::class)]
    private TransferReason $reason = TransferReason::REBALANCING;

    #[ORM\ManyToOne(targetEntity: Reservation::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Reservation $reservation = null;

    #[ORM\ManyToOne(targetEntity: Member::class, inversedBy: 'requestedTransfers')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Member $requestedByMember = null;

    #[ORM\Column]
    private \DateTimeImmutable $requestedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $receivedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    public function __construct()
    {
        $this->requestedAt = new \DateTimeImmutable();
    }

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

    public function getFromSite(): ?Site
    {
        return $this->fromSite;
    }

    public function setFromSite(?Site $fromSite): static
    {
        $this->fromSite = $fromSite;

        return $this;
    }

    public function getToSite(): ?Site
    {
        return $this->toSite;
    }

    public function setToSite(?Site $toSite): static
    {
        $this->toSite = $toSite;

        return $this;
    }

    public function getStatus(): TransferStatus
    {
        return $this->status;
    }

    public function setStatus(TransferStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getReason(): TransferReason
    {
        return $this->reason;
    }

    public function setReason(TransferReason $reason): static
    {
        $this->reason = $reason;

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

    public function getRequestedByMember(): ?Member
    {
        return $this->requestedByMember;
    }

    public function setRequestedByMember(?Member $requestedByMember): static
    {
        $this->requestedByMember = $requestedByMember;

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

    public function getReceivedAt(): ?\DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function setReceivedAt(?\DateTimeImmutable $receivedAt): static
    {
        $this->receivedAt = $receivedAt;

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

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function __toString(): string
    {
        return sprintf(
            'Transfert #%s — %s vers %s',
            $this->id ?? '?',
            $this->copy?->getInventoryCode() ?? '?',
            $this->toSite?->getName() ?? '?'
        );
    }
}
