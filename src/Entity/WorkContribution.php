<?php

namespace App\Entity;

use App\Enum\WorkContributionRole;
use App\Repository\WorkContributionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity(repositoryClass: WorkContributionRepository::class)]
#[ORM\Table(name: 'work_contribution')]
#[ORM\UniqueConstraint(name: 'uniq_work_contributor_role', columns: ['work_id', 'contributor_id', 'role'])]
#[ORM\Index(name: 'idx_work_contribution_position', columns: ['work_id', 'position'])]
#[UniqueEntity(
    fields: ['work', 'contributor', 'role'],
    message: 'Ce contributeur a déjà ce rôle sur cette œuvre.'
)]
class WorkContribution
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Work::class, inversedBy: 'contributions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Work $work = null;

    #[ORM\ManyToOne(targetEntity: Contributor::class, inversedBy: 'workContributions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Contributor $contributor = null;

    #[ORM\Column(length: 24, enumType: WorkContributionRole::class)]
    private WorkContributionRole $role = WorkContributionRole::AUTHOR;

    #[ORM\Column(type: 'smallint')]
    private int $position = 0;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getContributor(): ?Contributor
    {
        return $this->contributor;
    }

    public function setContributor(?Contributor $contributor): static
    {
        $this->contributor = $contributor;

        return $this;
    }

    public function getRole(): WorkContributionRole
    {
        return $this->role;
    }

    public function setRole(WorkContributionRole $role): static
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
