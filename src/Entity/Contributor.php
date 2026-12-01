<?php

namespace App\Entity;

use App\Enum\ContributorKind;
use App\Repository\ContributorRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ContributorRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(name: 'idx_contributor_last_name', columns: ['last_name'])]
#[ORM\Index(name: 'idx_contributor_display_name', columns: ['display_name'])]
class Contributor
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16, enumType: ContributorKind::class)]
    private ContributorKind $kind = ContributorKind::PERSON;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $firstName = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $lastName = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    private ?string $displayName = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $sortName = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $birthYear = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $deathYear = null;

    #[ORM\Column(length: 64, nullable: true, unique: true)]
    private ?string $openLibraryKey = null;

    /** @var Collection<int, WorkContribution> */
    #[ORM\OneToMany(targetEntity: WorkContribution::class, mappedBy: 'contributor')]
    private Collection $workContributions;

    /** @var Collection<int, EditionContribution> */
    #[ORM\OneToMany(targetEntity: EditionContribution::class, mappedBy: 'contributor')]
    private Collection $editionContributions;

    public function __construct()
    {
        $this->workContributions = new ArrayCollection();
        $this->editionContributions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getKind(): ContributorKind
    {
        return $this->kind;
    }

    public function setKind(ContributorKind $kind): static
    {
        $this->kind = $kind;

        return $this;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    public function getDisplayName(): ?string
    {
        return $this->displayName;
    }

    public function setDisplayName(string $displayName): static
    {
        $this->displayName = $displayName;

        return $this;
    }

    public function getSortName(): ?string
    {
        return $this->sortName;
    }

    public function setSortName(?string $sortName): static
    {
        $this->sortName = $sortName;

        return $this;
    }

    public function getBirthYear(): ?int
    {
        return $this->birthYear;
    }

    public function setBirthYear(?int $birthYear): static
    {
        $this->birthYear = $birthYear;

        return $this;
    }

    public function getDeathYear(): ?int
    {
        return $this->deathYear;
    }

    public function setDeathYear(?int $deathYear): static
    {
        $this->deathYear = $deathYear;

        return $this;
    }

    public function getOpenLibraryKey(): ?string
    {
        return $this->openLibraryKey;
    }

    public function setOpenLibraryKey(?string $openLibraryKey): static
    {
        $this->openLibraryKey = $openLibraryKey;

        return $this;
    }

    /** @return Collection<int, WorkContribution> */
    public function getWorkContributions(): Collection
    {
        return $this->workContributions;
    }

    /** @return Collection<int, EditionContribution> */
    public function getEditionContributions(): Collection
    {
        return $this->editionContributions;
    }

    public function __toString(): string
    {
        return (string) $this->displayName;
    }
}
