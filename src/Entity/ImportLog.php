<?php

namespace App\Entity;

use App\Enum\ImportStatus;
use App\Enum\MetadataSource;
use App\Repository\ImportLogRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Trace d'un import Open Library (niveau 4) : aucune écriture silencieuse.
 */
#[ORM\Entity(repositoryClass: ImportLogRepository::class)]
#[ORM\Table(name: 'import_log')]
#[ORM\Index(name: 'idx_import_log_isbn13', columns: ['isbn13'])]
#[ORM\Index(name: 'idx_import_log_created_at', columns: ['created_at'])]
class ImportLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 13, nullable: true)]
    private ?string $isbn13 = null;

    #[ORM\Column(length: 24, enumType: MetadataSource::class)]
    private MetadataSource $source = MetadataSource::OPEN_LIBRARY;

    #[ORM\Column(length: 16, enumType: ImportStatus::class)]
    private ImportStatus $status = ImportStatus::IMPORTED;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $message = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $payload = null;

    #[ORM\ManyToOne(targetEntity: Edition::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Edition $edition = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $performedBy = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getSource(): MetadataSource
    {
        return $this->source;
    }

    public function setSource(MetadataSource $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function getStatus(): ImportStatus
    {
        return $this->status;
    }

    public function setStatus(ImportStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(?string $message): static
    {
        $this->message = $message;

        return $this;
    }

    public function getPayload(): ?array
    {
        return $this->payload;
    }

    public function setPayload(?array $payload): static
    {
        $this->payload = $payload;

        return $this;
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

    public function getPerformedBy(): ?User
    {
        return $this->performedBy;
    }

    public function setPerformedBy(?User $performedBy): static
    {
        $this->performedBy = $performedBy;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function __toString(): string
    {
        return sprintf('%s — %s', $this->isbn13 ?? '-', $this->status->value);
    }
}
