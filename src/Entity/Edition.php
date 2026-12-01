<?php

namespace App\Entity;

use App\Enum\MetadataSource;
use App\Repository\EditionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EditionRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['isbn13'], message: 'Cet ISBN-13 est déjà utilisé par une autre édition.', ignoreNull: true)]
#[ORM\Index(name: 'idx_edition_work_year', columns: ['work_id', 'publication_year'])]
class Edition
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Work::class, inversedBy: 'editions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Work $work = null;

    #[ORM\Column(length: 13, nullable: true, unique: true)]
    #[Assert\Length(min: 13, max: 13)]
    #[Assert\Regex(pattern: '/^\d{13}$/', message: 'Un ISBN-13 contient 13 chiffres.')]
    private ?string $isbn13 = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $isbn10 = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $publisher = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 1400, max: 2100)]
    private ?int $publicationYear = null;

    #[ORM\Column(length: 5, nullable: true)]
    private ?string $language = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $pageCount = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $binding = null;

    #[ORM\Column(length: 512, nullable: true)]
    private ?string $coverUrl = null;

    #[ORM\Column(length: 24, nullable: true, enumType: MetadataSource::class)]
    private ?MetadataSource $metadataSource = null;

    #[ORM\Column]
    private bool $needsReview = false;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $rawOpenLibraryPayload = null;

    #[ORM\Column(length: 64, nullable: true, unique: true)]
    private ?string $openLibraryEditionKey = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    /** @var Collection<int, Copy> */
    #[ORM\OneToMany(targetEntity: Copy::class, mappedBy: 'edition')]
    private Collection $copies;

    /** @var Collection<int, EditionContribution> */
    #[ORM\OneToMany(targetEntity: EditionContribution::class, mappedBy: 'edition', cascade: ['persist'], orphanRemoval: true)]
    private Collection $contributions;

    public function __construct()
    {
        $this->copies = new ArrayCollection();
        $this->contributions = new ArrayCollection();
    }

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

    public function getIsbn13(): ?string
    {
        return $this->isbn13;
    }

    public function setIsbn13(?string $isbn13): static
    {
        $this->isbn13 = $isbn13;

        return $this;
    }

    public function getIsbn10(): ?string
    {
        return $this->isbn10;
    }

    public function setIsbn10(?string $isbn10): static
    {
        $this->isbn10 = $isbn10;

        return $this;
    }

    public function getPublisher(): ?string
    {
        return $this->publisher;
    }

    public function setPublisher(?string $publisher): static
    {
        $this->publisher = $publisher;

        return $this;
    }

    public function getPublicationYear(): ?int
    {
        return $this->publicationYear;
    }

    public function setPublicationYear(?int $publicationYear): static
    {
        $this->publicationYear = $publicationYear;

        return $this;
    }

    public function getLanguage(): ?string
    {
        return $this->language;
    }

    public function setLanguage(?string $language): static
    {
        $this->language = $language;

        return $this;
    }

    public function getPageCount(): ?int
    {
        return $this->pageCount;
    }

    public function setPageCount(?int $pageCount): static
    {
        $this->pageCount = $pageCount;

        return $this;
    }

    public function getBinding(): ?string
    {
        return $this->binding;
    }

    public function setBinding(?string $binding): static
    {
        $this->binding = $binding;

        return $this;
    }

    public function getCoverUrl(): ?string
    {
        return $this->coverUrl;
    }

    public function setCoverUrl(?string $coverUrl): static
    {
        $this->coverUrl = $coverUrl;

        return $this;
    }

    public function getMetadataSource(): ?MetadataSource
    {
        return $this->metadataSource;
    }

    public function setMetadataSource(?MetadataSource $metadataSource): static
    {
        $this->metadataSource = $metadataSource;

        return $this;
    }

    public function needsReview(): bool
    {
        return $this->needsReview;
    }

    public function setNeedsReview(bool $needsReview): static
    {
        $this->needsReview = $needsReview;

        return $this;
    }

    public function getRawOpenLibraryPayload(): ?array
    {
        return $this->rawOpenLibraryPayload;
    }

    public function setRawOpenLibraryPayload(?array $rawOpenLibraryPayload): static
    {
        $this->rawOpenLibraryPayload = $rawOpenLibraryPayload;

        return $this;
    }

    public function getOpenLibraryEditionKey(): ?string
    {
        return $this->openLibraryEditionKey;
    }

    public function setOpenLibraryEditionKey(?string $openLibraryEditionKey): static
    {
        $this->openLibraryEditionKey = $openLibraryEditionKey;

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

    /** @return Collection<int, Copy> */
    public function getCopies(): Collection
    {
        return $this->copies;
    }

    /** @return Collection<int, EditionContribution> */
    public function getContributions(): Collection
    {
        return $this->contributions;
    }

    public function getLabel(): string
    {
        $parts = array_filter([
            $this->publisher,
            $this->publicationYear,
            $this->isbn13 ? 'ISBN '.$this->isbn13 : null,
        ]);

        return $parts ? implode(' · ', $parts) : 'Édition sans métadonnées';
    }

    public function __toString(): string
    {
        return (string) ($this->work?->getTitle() ?? 'Édition').' — '.$this->getLabel();
    }
}
