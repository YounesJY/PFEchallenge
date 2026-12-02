<?php

namespace App\Tests\Unit;

use App\Entity\Contributor;
use App\Entity\Edition;
use App\Entity\ImportLog;
use App\Entity\Work;
use App\Entity\WorkContribution;
use App\Enum\ImportStatus;
use App\Enum\MetadataSource;
use App\Repository\ContributorRepository;
use App\Repository\EditionRepository;
use App\Repository\WorkRepository;
use App\Service\OpenLibraryClient;
use App\Service\OpenLibraryImporter;
use App\Service\OpenLibraryUnavailableException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * Règles d'import : ISBN-13 seul, catalogue prioritaire, notices
 * incomplètes signalées, aucune écriture silencieuse.
 */
#[AllowMockObjectsWithoutExpectations]
final class OpenLibraryImporterTest extends TestCase
{
    /** @var list<object> */
    private array $persisted = [];

    public function testAnInvalidIsbnIsLoggedWithoutCallingOpenLibrary(): void
    {
        $client = $this->createMock(OpenLibraryClient::class);
        $client->expects(self::never())->method('fetch');

        $log = $this->importer($client)->import('123');

        self::assertSame(ImportStatus::ERROR, $log->getStatus());
        self::assertNull($log->getIsbn13());
        self::assertSame([$log], $this->persisted);
    }

    public function testAnExistingEditionWinsOverOpenLibrary(): void
    {
        $existing = (new Edition())->setIsbn13('9780140328721');

        $client = $this->createMock(OpenLibraryClient::class);
        $client->expects(self::never())->method('fetch');

        $log = $this->importer($client, $existing)->import('978-0-14-032872-1');

        self::assertSame(ImportStatus::CONFLICT, $log->getStatus());
        self::assertSame($existing, $log->getEdition());
        self::assertSame([$log], $this->persisted, 'Le catalogue ne doit jamais être modifié.');
    }

    public function testAnUnknownIsbnIsLoggedAsNotFound(): void
    {
        $client = $this->createMock(OpenLibraryClient::class);
        $client->method('fetch')->willReturn(null);

        $log = $this->importer($client)->import('9780140328721');

        self::assertSame(ImportStatus::NOT_FOUND, $log->getStatus());
        self::assertSame('9780140328721', $log->getIsbn13());
    }

    public function testANoticeWithoutTitleIsLoggedAsPartialAndCreatesNothing(): void
    {
        $client = $this->createMock(OpenLibraryClient::class);
        $client->method('fetch')->willReturn($this->metadata(['title' => null, 'missing' => ['titre']]));

        $log = $this->importer($client)->import('9780140328721');

        self::assertSame(ImportStatus::PARTIAL, $log->getStatus());
        self::assertSame([$log], $this->persisted);
    }

    public function testACompleteNoticeCreatesWorkEditionAndAuthor(): void
    {
        $client = $this->createMock(OpenLibraryClient::class);
        $client->method('fetch')->willReturn($this->metadata());

        $log = $this->importer($client)->import('9780140328721');

        self::assertSame(ImportStatus::IMPORTED, $log->getStatus());

        $edition = $this->persistedOf(Edition::class)[0];
        self::assertSame('9780140328721', $edition->getIsbn13());
        self::assertSame('Puffin', $edition->getPublisher());
        self::assertSame(1988, $edition->getPublicationYear());
        self::assertSame(240, $edition->getPageCount());
        self::assertFalse($edition->needsReview());
        self::assertSame(MetadataSource::OPEN_LIBRARY, $edition->getMetadataSource());
        self::assertSame('/books/OL123M', $edition->getOpenLibraryEditionKey());
        self::assertSame($edition, $log->getEdition());

        $work = $this->persistedOf(Work::class)[0];
        self::assertSame('Matilda', $work->getTitle());
        self::assertSame('matilda', $work->getSlug());
        self::assertSame('/works/OL456W', $work->getOpenLibraryWorkKey());
        self::assertSame($work, $edition->getWork());

        $contribution = $this->persistedOf(WorkContribution::class)[0];
        self::assertSame($work, $contribution->getWork());
        self::assertSame('Roald Dahl', $contribution->getContributor()?->getDisplayName());
        self::assertSame(0, $contribution->getPosition());

        $contributor = $this->persistedOf(Contributor::class)[0];
        self::assertSame('Roald', $contributor->getFirstName());
        self::assertSame('Dahl', $contributor->getLastName());
    }

    public function testAnOutageIsLoggedAsErrorNotAsNotFound(): void
    {
        $client = $this->createMock(OpenLibraryClient::class);
        $client->method('fetch')->willThrowException(new OpenLibraryUnavailableException('down'));

        $log = $this->importer($client)->import('9780140328721');

        self::assertSame(ImportStatus::ERROR, $log->getStatus());
        self::assertSame([$log], $this->persisted);
    }

    public function testAPartialNoticeIsImportedForReview(): void
    {
        $client = $this->createMock(OpenLibraryClient::class);
        $client->method('fetch')->willReturn($this->metadata([
            'publisher' => null,
            'publicationYear' => null,
            'missing' => ['éditeur', 'année'],
        ]));

        $log = $this->importer($client)->import('9780140328721');

        self::assertSame(ImportStatus::PARTIAL, $log->getStatus());

        $edition = $this->persistedOf(Edition::class)[0];
        self::assertTrue($edition->needsReview());
        self::assertSame(MetadataSource::OPEN_LIBRARY_PARTIAL, $edition->getMetadataSource());
        self::assertNull($edition->getPublisher());
    }

    public function testBatchImportSkipsInvalidIsbnAndKeepsGoing(): void
    {
        $client = $this->createMock(OpenLibraryClient::class);
        $client->method('fetch')->willReturn($this->metadata());

        $logs = $this->importer($client)->importMany("9780140328721\npas-un-isbn\n9782070413119");

        self::assertCount(3, $logs);
        self::assertSame(ImportStatus::IMPORTED, $logs[0]->getStatus());
        self::assertSame(ImportStatus::ERROR, $logs[1]->getStatus());
        self::assertSame(ImportStatus::IMPORTED, $logs[2]->getStatus());
        self::assertCount(2, $this->persistedOf(Edition::class));
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function metadata(array $overrides = []): array
    {
        return array_merge([
            'isbn13' => '9780140328721',
            'title' => 'Matilda',
            'subtitle' => null,
            'authors' => ['Roald Dahl'],
            'publisher' => 'Puffin',
            'publicationYear' => 1988,
            'pageCount' => 240,
            'coverUrl' => 'https://covers.openlibrary.org/b/id/1-M.jpg',
            'editionKey' => '/books/OL123M',
            'workKey' => '/works/OL456W',
            'missing' => [],
            'raw' => ['title' => 'Matilda'],
        ], $overrides);
    }

    private function importer(OpenLibraryClient $client, ?Edition $existing = null): OpenLibraryImporter
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static fn (callable $callback): mixed => $callback()
        );
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });

        $editions = $this->createMock(EditionRepository::class);
        $editions->method('findOneBy')->willReturn($existing);

        $works = $this->createMock(WorkRepository::class);
        $works->method('findOneBy')->willReturn(null);

        $contributors = $this->createMock(ContributorRepository::class);
        $contributors->method('findOneBy')->willReturn(null);

        return new OpenLibraryImporter($entityManager, $client, $editions, $works, $contributors);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function persistedOf(string $class): array
    {
        return array_values(array_filter(
            $this->persisted,
            static fn (object $entity): bool => $entity instanceof $class
        ));
    }
}
