<?php

namespace App\Tests\Functional;

use App\Entity\Edition;
use App\Entity\ImportLog;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\ImportStatus;
use App\Repository\ImportLogRepository;
use App\Service\OpenLibraryClient;
use App\Tests\Support\RequiresDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Écran d'import Open Library : formulaire, journal et filtre par statut.
 *
 * Le client HTTP est remplacé par un double : le test ne dépend pas du
 * réseau et peut fabriquer une notice complète, un conflit ou un ISBN
 * invalide à volonté.
 */
final class ImportAdminTest extends WebTestCase
{
    use RequiresDatabase;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private User $librarian;
    private int $maxLogId;
    private int $maxEditionId;
    private int $maxWorkId;
    private int $maxContributorId;

    protected function setUp(): void
    {
        $this->skipWithoutDatabaseConnection();
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        $this->librarian = $this->entityManager->getRepository(User::class)
            ->findOneBy(['email' => 'bibliothecaire@mediatheque.test'])
            ?? throw new \RuntimeException('Compte bibliothécaire absent : charger les fixtures.');

        $connection = $this->entityManager->getConnection();
        $this->maxLogId = (int) $connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM import_log');
        $this->maxEditionId = (int) $connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM edition');
        $this->maxWorkId = (int) $connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM work');
        $this->maxContributorId = (int) $connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM contributor');

        // Le noyau est redémarré entre deux requêtes : sans cela, le client
        // HTTP simulé installé dans le conteneur serait perdu.
        $this->client->disableReboot();
        $this->client->loginUser($this->librarian);
    }

    protected function tearDown(): void
    {
        $connection = $this->entityManager->getConnection();

        $connection->executeStatement('DELETE FROM import_log WHERE id > ?', [$this->maxLogId]);
        $connection->executeStatement('DELETE FROM edition WHERE id > ?', [$this->maxEditionId]);
        $connection->executeStatement('DELETE FROM work_contribution WHERE work_id > ?', [$this->maxWorkId]);
        $connection->executeStatement('DELETE FROM work WHERE id > ?', [$this->maxWorkId]);
        $connection->executeStatement('DELETE FROM contributor WHERE id > ?', [$this->maxContributorId]);

        parent::tearDown();
    }

    public function testAnImportCreatesTheNoticeAndLogsIt(): void
    {
        $this->fakeOpenLibrary([
            '9780306406157' => $this->notice('Le Nom de la rose', 'Umberto Eco', '/works/OLTESTW1'),
        ]);

        $this->submitImport('978-0-306-40615-7');

        self::assertResponseRedirects('/admin/imports', 303);
        $this->client->followRedirect();

        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('1 ISBN traité', $content);
        self::assertStringContainsString('Importé', $content);
        self::assertStringContainsString('Le Nom de la rose', $content);
        self::assertStringContainsString('9780306406157', $content);

        $edition = $this->entityManager->getRepository(Edition::class)
            ->findOneBy(['isbn13' => '9780306406157']);

        self::assertNotNull($edition);
        self::assertSame('Le Nom de la rose', $edition->getWork()?->getTitle());
        self::assertSame(
            'Umberto Eco',
            $edition->getWork()?->getContributions()->first()?->getContributor()?->getDisplayName()
        );

        $log = $this->lastLog();
        self::assertSame(ImportStatus::IMPORTED, $log->getStatus());
        self::assertSame('9780306406157', $log->getIsbn13());
        self::assertSame($edition->getId(), $log->getEdition()?->getId());
        self::assertSame($this->librarian->getEmail(), $log->getPerformedBy()?->getEmail());
    }

    public function testAnExistingEditionIsNeverOverwritten(): void
    {
        $work = $this->entityManager->getRepository(Work::class)->findOneBy([])
            ?? throw new \RuntimeException('Aucune œuvre en base : charger les fixtures.');

        $existing = (new Edition())
            ->setIsbn13('9780306406157')
            ->setWork($work);
        $this->entityManager->persist($existing);
        $this->entityManager->flush();

        $titleBefore = $work->getTitle();
        $this->fakeOpenLibrary([
            '9780306406157' => $this->notice('Titre frauduleux', 'Auteur inconnu', '/works/OLTESTW2'),
        ]);

        $this->submitImport('9780306406157');

        $this->entityManager->clear();
        $reloaded = $this->entityManager->getRepository(Edition::class)
            ->findOneBy(['isbn13' => '9780306406157']);

        self::assertSame($titleBefore, $reloaded?->getWork()?->getTitle(), 'Le catalogue fait foi.');
        self::assertSame(ImportStatus::CONFLICT, $this->lastLog()->getStatus());
    }

    public function testAnInvalidIsbnIsRejectedWithoutTouchingTheCatalogue(): void
    {
        $editionsBefore = (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM edition');

        $this->submitImport('123');

        $this->client->followRedirect();
        self::assertStringContainsString('Erreur', (string) $this->client->getResponse()->getContent());

        $log = $this->lastLog();
        self::assertSame(ImportStatus::ERROR, $log->getStatus());
        self::assertNull($log->getIsbn13());
        self::assertSame(
            $editionsBefore,
            (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM edition')
        );
    }

    public function testTheJournalCanBeFilteredByStatus(): void
    {
        $this->fakeOpenLibrary([
            '9780306406157' => $this->notice('Le Nom de la rose', 'Umberto Eco', '/works/OLTESTW3'),
        ]);
        $this->submitImport('9780306406157');

        $work = $this->entityManager->getRepository(Work::class)->findOneBy([]);
        $this->entityManager->persist((new Edition())->setIsbn13('9780140328721')->setWork($work));
        $this->entityManager->flush();
        $this->submitImport('9780140328721');

        $this->client->request('GET', '/admin/imports?statut=CONFLICT');
        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('9780140328721', $content);
        self::assertStringNotContainsString('9780306406157', $content);

        $this->client->request('GET', '/admin/imports?statut=IMPORTED');
        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('9780306406157', $content);
        self::assertStringNotContainsString('9780140328721', $content);
    }

    public function testTheJournalIsPaginated(): void
    {
        $connection = $this->entityManager->getConnection();
        for ($i = 0; $i < 31; ++$i) {
            $connection->executeStatement(
                "INSERT INTO import_log (isbn13, source, status, message, created_at)
                 VALUES ('9780306406157', 'OPEN_LIBRARY', 'IMPORTED', 'entrée de test', NOW())"
            );
        }

        $this->client->request('GET', '/admin/imports?page=2');

        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Page 2', $content);
        self::assertStringContainsString('par page', $content);
    }

    private function submitImport(string $isbns): void
    {
        $crawler = $this->client->request('GET', '/admin/imports/new');
        $token = (string) $crawler->filter('input[name="import_request[_token]"]')->attr('value');

        $this->client->request(
            'POST',
            '/admin/imports/new',
            ['import_request' => ['isbns' => $isbns, '_token' => $token]],
            [],
            ['HTTP_SEC_FETCH_SITE' => 'same-origin']
        );
    }

    private function lastLog(): ImportLog
    {
        $this->entityManager->clear();

        return static::getContainer()->get(ImportLogRepository::class)->findOneBy([], ['id' => 'DESC'])
            ?? throw new \RuntimeException('Aucun journal d’import.');
    }

    /** @param array<string, array<string, mixed>> $notices */
    private function fakeOpenLibrary(array $notices): void
    {
        $http = new MockHttpClient(function (string $method, string $url) use ($notices): MockResponse {
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            $isbn = str_replace('ISBN:', '', (string) ($query['bibkeys'] ?? ''));

            $payload = isset($notices[$isbn]) ? ['ISBN:'.$isbn => $notices[$isbn]] : [];

            return new MockResponse(json_encode($payload, \JSON_THROW_ON_ERROR), ['http_code' => 200]);
        });

        static::getContainer()->set(OpenLibraryClient::class, new OpenLibraryClient($http));
    }

    /** @return array<string, mixed> */
    private function notice(string $title, string $author, string $workKey): array
    {
        return [
            'title' => $title,
            'authors' => [['name' => $author]],
            'publishers' => [['name' => 'Éditions du Test']],
            'publish_date' => '1988',
            'number_of_pages' => 320,
            'cover' => ['medium' => 'https://covers.openlibrary.org/b/id/1-M.jpg'],
            'key' => '/books/OLTESTM1',
            'works' => [['key' => $workKey]],
        ];
    }
}
