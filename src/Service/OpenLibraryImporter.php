<?php

namespace App\Service;

use App\Entity\Contributor;
use App\Entity\Edition;
use App\Entity\ImportLog;
use App\Entity\User;
use App\Entity\Work;
use App\Entity\WorkContribution;
use App\Enum\ImportStatus;
use App\Enum\MetadataSource;
use App\Enum\WorkContributionRole;
use App\Repository\ContributorRepository;
use App\Repository\EditionRepository;
use App\Repository\WorkRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Import Open Library par ISBN (niveau 4).
 *
 * Règles verrouillées (docs/DECISIONS.md) :
 * - l'ISBN-13 est la seule clé de rapprochement ;
 * - le catalogue fait foi : une édition déjà présente n'est jamais écrasée ;
 * - une notice incomplète est importée en `needsReview`, avec les champs
 *   manquants listés dans le journal ;
 * - chaque tentative laisse une trace dans `import_log`, succès ou échec.
 */
final class OpenLibraryImporter
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OpenLibraryClient $client,
        private readonly EditionRepository $editions,
        private readonly WorkRepository $works,
        private readonly ContributorRepository $contributors,
    ) {
    }

    /**
     * @return list<ImportLog>
     */
    public function importMany(string $rawIsbns, ?User $performedBy = null): array
    {
        $logs = [];

        foreach (preg_split('/[\s,;]+/', $rawIsbns) ?: [] as $candidate) {
            $candidate = trim($candidate);
            if ('' === $candidate) {
                continue;
            }

            $logs[] = $this->import($candidate, $performedBy);
        }

        return $logs;
    }

    public function import(string $rawIsbn, ?User $performedBy = null): ImportLog
    {
        return $this->entityManager->wrapInTransaction(function () use ($rawIsbn, $performedBy): ImportLog {
            $isbn13 = IsbnNormalizer::toIsbn13($rawIsbn);

            $log = (new ImportLog())
                ->setIsbn13($isbn13)
                ->setPerformedBy($performedBy)
                ->setSource(MetadataSource::OPEN_LIBRARY);

            if (null === $isbn13) {
                return $this->save($log
                    ->setStatus(ImportStatus::ERROR)
                    ->setMessage(sprintf('ISBN invalide : « %s » n’a pas de clé de contrôle valide.', $rawIsbn)));
            }

            $existing = $this->editions->findOneBy(['isbn13' => $isbn13]);
            if (null !== $existing) {
                return $this->save($log
                    ->setStatus(ImportStatus::CONFLICT)
                    ->setEdition($existing)
                    ->setMessage('Le catalogue fait foi : cette édition est déjà présente, rien n’a été modifié.'));
            }

            try {
                $metadata = $this->client->fetch($isbn13);
            } catch (OpenLibraryUnavailableException) {
                return $this->save($log
                    ->setStatus(ImportStatus::ERROR)
                    ->setMessage('Open Library est indisponible : réessayez dans un instant.'));
            }

            if (null === $metadata) {
                return $this->save($log
                    ->setStatus(ImportStatus::NOT_FOUND)
                    ->setMessage('Aucune notice Open Library exploitable pour cet ISBN.'));
            }

            if (null === $metadata['title']) {
                return $this->save($log
                    ->setStatus(ImportStatus::PARTIAL)
                    ->setPayload($metadata['raw'])
                    ->setMessage('Notice incomplète : titre absent, aucune œuvre créée.'));
            }

            $work = $this->resolveWork($metadata);
            $partial = [] !== $metadata['missing'];

            $edition = (new Edition())
                ->setWork($work)
                ->setIsbn13($isbn13)
                ->setPublisher($metadata['publisher'])
                ->setPublicationYear($metadata['publicationYear'])
                ->setPageCount($metadata['pageCount'])
                ->setCoverUrl($metadata['coverUrl'])
                ->setOpenLibraryEditionKey($metadata['editionKey'])
                ->setRawOpenLibraryPayload($metadata['raw'])
                ->setMetadataSource($partial ? MetadataSource::OPEN_LIBRARY_PARTIAL : MetadataSource::OPEN_LIBRARY)
                ->setNeedsReview($partial);

            $this->entityManager->persist($edition);

            $log->setEdition($edition)->setPayload($metadata['raw']);

            if ($partial) {
                $log->setStatus(ImportStatus::PARTIAL)
                    ->setMessage(sprintf(
                        'Édition importée avec des champs manquants (%s) : à compléter dans le back-office.',
                        implode(', ', $metadata['missing'])
                    ));
            } else {
                $log->setStatus(ImportStatus::IMPORTED)
                    ->setMessage('Édition importée depuis Open Library.');
            }

            return $this->save($log);
        });
    }

    /**
     * Une œuvre déjà importée (même clé Open Library) reçoit la nouvelle
     * édition ; sinon une œuvre est créée.
     *
     * @param array{
     *     title: string|null, subtitle: string|null, authors: list<string>,
     *     publisher: string|null, publicationYear: int|null, coverUrl: string|null,
     *     workKey: string|null, raw: array<string, mixed>
     * } $metadata
     */
    private function resolveWork(array $metadata): Work
    {
        $workKey = $metadata['workKey'];
        if (null !== $workKey) {
            $existing = $this->works->findOneBy(['openLibraryWorkKey' => $workKey]);
            if (null !== $existing) {
                return $existing;
            }
        }

        $title = (string) $metadata['title'];

        $work = (new Work())
            ->setTitle($title)
            ->setSortTitle(mb_strtolower($title))
            ->setSubtitle($metadata['subtitle'])
            ->setSlug($this->uniqueSlug($title))
            ->setFirstPublicationYear($metadata['publicationYear'])
            ->setCoverUrl($metadata['coverUrl'])
            ->setOpenLibraryWorkKey($workKey);

        $this->entityManager->persist($work);

        $position = 0;
        foreach (array_unique($metadata['authors']) as $authorName) {
            $contributor = $this->resolveContributor($authorName);

            $this->entityManager->persist(
                (new WorkContribution())
                    ->setWork($work)
                    ->setContributor($contributor)
                    ->setRole(WorkContributionRole::AUTHOR)
                    ->setPosition($position++)
            );
        }

        return $work;
    }

    private function resolveContributor(string $name): Contributor
    {
        $existing = $this->contributors->findOneBy(['displayName' => $name]);
        if (null !== $existing) {
            return $existing;
        }

        $parts = preg_split('/\s+/', $name) ?: [$name];
        $lastName = (string) array_pop($parts);
        $firstName = [] === $parts ? null : implode(' ', $parts);

        $contributor = (new Contributor())
            ->setDisplayName($name)
            ->setFirstName($firstName)
            ->setLastName($lastName);

        $this->entityManager->persist($contributor);

        return $contributor;
    }

    private function uniqueSlug(string $title): string
    {
        $slugger = new AsciiSlugger('fr');
        $base = $slugger->slug($title)->lower()->toString();
        if ('' === $base) {
            $base = 'oeuvre';
        }

        $slug = $base;
        $suffix = 2;
        while (null !== $this->works->findOneBy(['slug' => $slug])) {
            $slug = $base.'-'.$suffix;
            ++$suffix;
        }

        return $slug;
    }

    private function save(ImportLog $log): ImportLog
    {
        $this->entityManager->persist($log);

        return $log;
    }
}
