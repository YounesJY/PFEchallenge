<?php

namespace App\Entity;

use App\Enum\MediaType;
use App\Repository\WorkRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: WorkRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['slug'], message: 'Ce slug d\'œuvre est déjà utilisé.')]
class Work
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $title = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $sortTitle = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $subtitle = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $originalTitle = null;

    #[ORM\Column(length: 5, nullable: true)]
    #[Assert\Length(max: 5)]
    private ?string $originalLanguage = null;

    #[ORM\Column(length: 16, enumType: MediaType::class)]
    private MediaType $mediaType = MediaType::BOOK;

    #[ORM\ManyToOne(targetEntity: Category::class, inversedBy: 'works')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Category $category = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: -3000, max: 2100)]
    private ?int $firstPublicationYear = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 512, nullable: true)]
    private ?string $coverUrl = null;

    #[ORM\Column(length: 255, unique: true)]
    private ?string $slug = null;

    #[ORM\Column(length: 64, nullable: true, unique: true)]
    private ?string $openLibraryWorkKey = null;

    /** @var Collection<int, Edition> */
    #[ORM\OneToMany(targetEntity: Edition::class, mappedBy: 'work', cascade: ['persist'], orphanRemoval: true)]
    private Collection $editions;

    /** @var Collection<int, WorkContribution> */
    #[ORM\OneToMany(targetEntity: WorkContribution::class, mappedBy: 'work', cascade: ['persist'], orphanRemoval: true)]
    private Collection $contributions;

    /** @var Collection<int, Reservation> */
    #[ORM\OneToMany(targetEntity: Reservation::class, mappedBy: 'work')]
    private Collection $reservations;

    public function __construct()
    {
        $this->editions = new ArrayCollection();
        $this->contributions = new ArrayCollection();
        $this->reservations = new ArrayCollection();
    }

    #[ORM\PrePersist]
    public function initializeSlug(): void
    {
        if (null === $this->slug || '' === $this->slug) {
            $this->slug = self::slugify((string) $this->title);
        }
    }

    public static function slugify(string $value): string
    {
        $value = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $value) ?: $value;
        $value = preg_replace('/[^a-z0-9]+/', '-', strtolower($value)) ?? '';

        return trim($value, '-') ?: 'oeuvre';
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getSortTitle(): ?string
    {
        return $this->sortTitle;
    }

    public function setSortTitle(?string $sortTitle): static
    {
        $this->sortTitle = $sortTitle;

        return $this;
    }

    public function getSubtitle(): ?string
    {
        return $this->subtitle;
    }

    public function setSubtitle(?string $subtitle): static
    {
        $this->subtitle = $subtitle;

        return $this;
    }

    public function getOriginalTitle(): ?string
    {
        return $this->originalTitle;
    }

    public function setOriginalTitle(?string $originalTitle): static
    {
        $this->originalTitle = $originalTitle;

        return $this;
    }

    public function getOriginalLanguage(): ?string
    {
        return $this->originalLanguage;
    }

    public function setOriginalLanguage(?string $originalLanguage): static
    {
        $this->originalLanguage = $originalLanguage;

        return $this;
    }

    public function getMediaType(): MediaType
    {
        return $this->mediaType;
    }

    public function setMediaType(MediaType $mediaType): static
    {
        $this->mediaType = $mediaType;

        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getFirstPublicationYear(): ?int
    {
        return $this->firstPublicationYear;
    }

    public function setFirstPublicationYear(?int $firstPublicationYear): static
    {
        $this->firstPublicationYear = $firstPublicationYear;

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

    public function getCoverUrl(): ?string
    {
        return $this->coverUrl;
    }

    public function setCoverUrl(?string $coverUrl): static
    {
        $this->coverUrl = $coverUrl;

        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getOpenLibraryWorkKey(): ?string
    {
        return $this->openLibraryWorkKey;
    }

    public function setOpenLibraryWorkKey(?string $openLibraryWorkKey): static
    {
        $this->openLibraryWorkKey = $openLibraryWorkKey;

        return $this;
    }

    /** @return Collection<int, Edition> */
    public function getEditions(): Collection
    {
        return $this->editions;
    }

    /** @return Collection<int, WorkContribution> */
    public function getContributions(): Collection
    {
        return $this->contributions;
    }

    /** @return Collection<int, Reservation> */
    public function getReservations(): Collection
    {
        return $this->reservations;
    }

    public function __toString(): string
    {
        return (string) $this->title;
    }
}
