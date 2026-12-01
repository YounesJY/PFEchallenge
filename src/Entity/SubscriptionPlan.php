<?php

namespace App\Entity;

use App\Repository\SubscriptionPlanRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Seule source des quotas et des durées de prêt (voir docs/MODELE.md §6).
 */
#[ORM\Entity(repositoryClass: SubscriptionPlanRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['code'], message: 'Ce code de formule est déjà utilisé.')]
class SubscriptionPlan
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 32, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 32)]
    private ?string $code = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private ?string $name = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: 'smallint')]
    #[Assert\PositiveOrZero]
    private int $maxConcurrentLoans = 5;

    #[ORM\Column(type: 'smallint')]
    #[Assert\Positive]
    private int $loanDurationDays = 21;

    #[ORM\Column(type: 'smallint')]
    #[Assert\PositiveOrZero]
    private int $maxRenewals = 1;

    #[ORM\Column(type: 'smallint')]
    #[Assert\Positive]
    private int $renewalDurationDays = 14;

    #[ORM\Column(type: 'smallint')]
    #[Assert\PositiveOrZero]
    private int $maxConcurrentReservations = 3;

    #[ORM\Column(type: 'decimal', precision: 8, scale: 2)]
    #[Assert\PositiveOrZero]
    private string $annualFee = '0.00';

    #[ORM\Column]
    private bool $isActive = true;

    /** @var Collection<int, Member> */
    #[ORM\OneToMany(targetEntity: Member::class, mappedBy: 'subscriptionPlan')]
    private Collection $members;

    public function __construct()
    {
        $this->members = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = $code;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getMaxConcurrentLoans(): int
    {
        return $this->maxConcurrentLoans;
    }

    public function setMaxConcurrentLoans(int $maxConcurrentLoans): static
    {
        $this->maxConcurrentLoans = $maxConcurrentLoans;

        return $this;
    }

    public function getLoanDurationDays(): int
    {
        return $this->loanDurationDays;
    }

    public function setLoanDurationDays(int $loanDurationDays): static
    {
        $this->loanDurationDays = $loanDurationDays;

        return $this;
    }

    public function getMaxRenewals(): int
    {
        return $this->maxRenewals;
    }

    public function setMaxRenewals(int $maxRenewals): static
    {
        $this->maxRenewals = $maxRenewals;

        return $this;
    }

    public function getRenewalDurationDays(): int
    {
        return $this->renewalDurationDays;
    }

    public function setRenewalDurationDays(int $renewalDurationDays): static
    {
        $this->renewalDurationDays = $renewalDurationDays;

        return $this;
    }

    public function getMaxConcurrentReservations(): int
    {
        return $this->maxConcurrentReservations;
    }

    public function setMaxConcurrentReservations(int $maxConcurrentReservations): static
    {
        $this->maxConcurrentReservations = $maxConcurrentReservations;

        return $this;
    }

    public function getAnnualFee(): string
    {
        return $this->annualFee;
    }

    public function setAnnualFee(string $annualFee): static
    {
        $this->annualFee = $annualFee;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    /** @return Collection<int, Member> */
    public function getMembers(): Collection
    {
        return $this->members;
    }

    public function __toString(): string
    {
        return (string) ($this->name ?? $this->code ?? 'Formule');
    }
}
