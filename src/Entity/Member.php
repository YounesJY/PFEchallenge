<?php

namespace App\Entity;

use App\Enum\MemberStatus;
use App\Repository\MemberRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: MemberRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(name: 'idx_member_status', columns: ['status'])]
#[UniqueEntity(fields: ['cardNumber'], message: 'Ce numéro de carte est déjà attribué.')]
#[UniqueEntity(fields: ['email'], message: 'Un adhérent utilise déjà cette adresse e-mail.')]
class Member
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 24, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 24)]
    private ?string $cardNumber = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    private ?string $firstName = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    private ?string $lastName = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    private ?string $email = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $birthDate = null;

    #[ORM\ManyToOne(targetEntity: Site::class, inversedBy: 'members')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Site $homeSite = null;

    #[ORM\ManyToOne(targetEntity: SubscriptionPlan::class, inversedBy: 'members')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Assert\NotNull(message: 'Une formule d’abonnement est obligatoire.')]
    private ?SubscriptionPlan $subscriptionPlan = null;

    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $subscriptionStartDate = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $subscriptionEndDate = null;

    #[ORM\Column(length: 16, enumType: MemberStatus::class)]
    private MemberStatus $status = MemberStatus::ACTIVE;

    /** @var Collection<int, Loan> */
    #[ORM\OneToMany(targetEntity: Loan::class, mappedBy: 'member')]
    private Collection $loans;

    /** @var Collection<int, Reservation> */
    #[ORM\OneToMany(targetEntity: Reservation::class, mappedBy: 'member')]
    private Collection $reservations;

    /** @var Collection<int, Penalty> */
    #[ORM\OneToMany(targetEntity: Penalty::class, mappedBy: 'member')]
    private Collection $penalties;

    /** @var Collection<int, Transfer> */
    #[ORM\OneToMany(targetEntity: Transfer::class, mappedBy: 'requestedByMember')]
    private Collection $requestedTransfers;

    public function __construct()
    {
        $this->loans = new ArrayCollection();
        $this->reservations = new ArrayCollection();
        $this->penalties = new ArrayCollection();
        $this->requestedTransfers = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCardNumber(): ?string
    {
        return $this->cardNumber;
    }

    public function setCardNumber(string $cardNumber): static
    {
        $this->cardNumber = $cardNumber;

        return $this;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    public function getFullName(): string
    {
        return trim(sprintf('%s %s', $this->firstName ?? '', $this->lastName ?? ''));
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): static
    {
        $this->phone = $phone;

        return $this;
    }

    public function getBirthDate(): ?\DateTimeImmutable
    {
        return $this->birthDate;
    }

    public function setBirthDate(?\DateTimeImmutable $birthDate): static
    {
        $this->birthDate = $birthDate;

        return $this;
    }

    public function getHomeSite(): ?Site
    {
        return $this->homeSite;
    }

    public function setHomeSite(?Site $homeSite): static
    {
        $this->homeSite = $homeSite;

        return $this;
    }

    public function getSubscriptionPlan(): ?SubscriptionPlan
    {
        return $this->subscriptionPlan;
    }

    public function setSubscriptionPlan(?SubscriptionPlan $subscriptionPlan): static
    {
        $this->subscriptionPlan = $subscriptionPlan;

        return $this;
    }

    public function getSubscriptionStartDate(): ?\DateTimeImmutable
    {
        return $this->subscriptionStartDate;
    }

    public function setSubscriptionStartDate(\DateTimeImmutable $subscriptionStartDate): static
    {
        $this->subscriptionStartDate = $subscriptionStartDate;

        return $this;
    }

    public function getSubscriptionEndDate(): ?\DateTimeImmutable
    {
        return $this->subscriptionEndDate;
    }

    public function setSubscriptionEndDate(?\DateTimeImmutable $subscriptionEndDate): static
    {
        $this->subscriptionEndDate = $subscriptionEndDate;

        return $this;
    }

    public function getStatus(): MemberStatus
    {
        return $this->status;
    }

    public function setStatus(MemberStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    /**
     * Validité des dates d'abonnement uniquement : le statut (suspendu,
     * expiré) est dérivé ailleurs, sinon une suspension ferait passer
     * l'adhérent pour « abonnement expiré ».
     */
    public function isSubscriptionValidAt(\DateTimeImmutable $date): bool
    {
        if (null !== $this->subscriptionStartDate && $this->subscriptionStartDate > $date) {
            return false;
        }

        return null === $this->subscriptionEndDate || $this->subscriptionEndDate >= $date;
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

    /** @return Collection<int, Penalty> */
    public function getPenalties(): Collection
    {
        return $this->penalties;
    }

    /** @return Collection<int, Transfer> */
    public function getRequestedTransfers(): Collection
    {
        return $this->requestedTransfers;
    }

    public function __toString(): string
    {
        return sprintf('%s (%s)', $this->getFullName(), $this->cardNumber ?? '?');
    }
}
