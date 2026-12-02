<?php

namespace App\Entity;

use App\Enum\CopyCondition;
use App\Enum\CopyStatus;
use App\Repository\CopyRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CopyRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(name: 'idx_copy_site_status', columns: ['site_id', 'status'])]
#[ORM\Index(name: 'idx_copy_edition_status', columns: ['edition_id', 'status'])]
#[UniqueEntity(fields: ['inventoryCode'], message: 'Cette cote est déjà utilisée par un autre exemplaire.')]
class Copy
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Edition::class, inversedBy: 'copies')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Edition $edition = null;

    #[ORM\ManyToOne(targetEntity: Site::class, inversedBy: 'copies')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Site $site = null;

    #[ORM\ManyToOne(targetEntity: Site::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Site $owningSite = null;

    #[ORM\Column(length: 32, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 32)]
    private ?string $inventoryCode = null;

    #[ORM\Column(length: 16, enumType: CopyStatus::class)]
    private CopyStatus $status = CopyStatus::AVAILABLE;

    // `condition` est un mot réservé MySQL 8 : la colonne porte un nom sûr,
    // la propriété PHP garde son nom métier.
    #[ORM\Column(name: 'copy_condition', length: 16, enumType: CopyCondition::class)]
    private CopyCondition $condition = CopyCondition::GOOD;

    #[ORM\Column]
    private bool $isLoanable = true;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $locationCode = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $acquiredAt = null;

    #[ORM\Column(type: 'decimal', precision: 8, scale: 2, nullable: true)]
    private ?string $acquisitionPrice = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $withdrawnAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    /** @var Collection<int, Loan> */
    #[ORM\OneToMany(targetEntity: Loan::class, mappedBy: 'copy')]
    private Collection $loans;

    /** @var Collection<int, Reservation> */
    #[ORM\OneToMany(targetEntity: Reservation::class, mappedBy: 'copy')]
    private Collection $reservations;

    /** @var Collection<int, Transfer> */
    #[ORM\OneToMany(targetEntity: Transfer::class, mappedBy: 'copy')]
    private Collection $transfers;

    public function __construct()
    {
        $this->loans = new ArrayCollection();
        $this->reservations = new ArrayCollection();
        $this->transfers = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEdition(): ?Edition
    {
        return $this->edition;
    }

    public function setEdition(?Edition $edition): static
    {
        $this->edition = $edition;

        return $this;
    }

    public function getSite(): ?Site
    {
        return $this->site;
    }

    public function setSite(?Site $site): static
    {
        $this->site = $site;
        $this->owningSite ??= $site;

        return $this;
    }

    public function getOwningSite(): ?Site
    {
        return $this->owningSite;
    }

    public function setOwningSite(?Site $owningSite): static
    {
        $this->owningSite = $owningSite;

        return $this;
    }

    public function getInventoryCode(): ?string
    {
        return $this->inventoryCode;
    }

    public function setInventoryCode(string $inventoryCode): static
    {
        $this->inventoryCode = $inventoryCode;

        return $this;
    }

    public function getStatus(): CopyStatus
    {
        return $this->status;
    }

    public function setStatus(CopyStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getCondition(): CopyCondition
    {
        return $this->condition;
    }

    public function setCondition(CopyCondition $condition): static
    {
        $this->condition = $condition;

        return $this;
    }

    public function isLoanable(): bool
    {
        return $this->isLoanable;
    }

    public function setIsLoanable(bool $isLoanable): static
    {
        $this->isLoanable = $isLoanable;

        return $this;
    }

    public function getLocationCode(): ?string
    {
        return $this->locationCode;
    }

    public function setLocationCode(?string $locationCode): static
    {
        $this->locationCode = $locationCode;

        return $this;
    }

    public function getAcquiredAt(): ?\DateTimeImmutable
    {
        return $this->acquiredAt;
    }

    public function setAcquiredAt(?\DateTimeImmutable $acquiredAt): static
    {
        $this->acquiredAt = $acquiredAt;

        return $this;
    }

    public function getAcquisitionPrice(): ?string
    {
        return $this->acquisitionPrice;
    }

    public function setAcquisitionPrice(?string $acquisitionPrice): static
    {
        $this->acquisitionPrice = $acquisitionPrice;

        return $this;
    }

    public function getWithdrawnAt(): ?\DateTimeImmutable
    {
        return $this->withdrawnAt;
    }

    public function setWithdrawnAt(?\DateTimeImmutable $withdrawnAt): static
    {
        $this->withdrawnAt = $withdrawnAt;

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

    /** @return Collection<int, Loan> */
    public function getLoans(): Collection
    {
        return $this->loans;
    }

    /** @return Collection<int, Reservation> */
    public function getReservations(): Collection
    {
        return $this->reservations;
    }

    /** @return Collection<int, Transfer> */
    public function getTransfers(): Collection
    {
        return $this->transfers;
    }

    public function isAvailable(): bool
    {
        return CopyStatus::AVAILABLE === $this->status && $this->isLoanable;
    }

    public function __toString(): string
    {
        return $this->inventoryCode ?? 'Exemplaire';
    }
}
