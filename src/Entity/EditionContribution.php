<?php

namespace App\Entity;

use App\Enum\EditionContributionRole;
use App\Repository\EditionContributionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity(repositoryClass: EditionContributionRepository::class)]
#[ORM\Table(name: 'edition_contribution')]
#[ORM\UniqueConstraint(name: 'uniq_edition_contributor_role', columns: ['edition_id', 'contributor_id', 'role'])]
#[ORM\Index(name: 'idx_edition_contribution_position', columns: ['edition_id', 'position'])]
#[UniqueEntity(
    fields: ['edition', 'contributor', 'role'],
    message: 'Ce contributeur a déjà ce rôle sur cette édition.'
)]
class EditionContribution
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Edition::class, inversedBy: 'contributions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Edition $edition = null;

    #[ORM\ManyToOne(targetEntity: Contributor::class, inversedBy: 'editionContributions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Contributor $contributor = null;

    #[ORM\Column(length: 24, enumType: EditionContributionRole::class)]
    private EditionContributionRole $role = EditionContributionRole::TRANSLATOR;

    #[ORM\Column(type: 'smallint')]
    private int $position = 0;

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

    public function getContributor(): ?Contributor
    {
        return $this->contributor;
    }

    public function setContributor(?Contributor $contributor): static
    {
        $this->contributor = $contributor;

        return $this;
    }

    public function getRole(): EditionContributionRole
    {
        return $this->role;
    }

    public function setRole(EditionContributionRole $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function __toString(): string
    {
        return sprintf('%s (%s)', $this->contributor?->getDisplayName() ?? '?', $this->role->value);
    }
}
