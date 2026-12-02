<?php

namespace App\Tests\Functional;

use App\Entity\ImportLog;
use App\Entity\User;
use App\Enum\ImportStatus;
use App\Message\ImportIsbnBatch;
use App\MessageHandler\ImportIsbnBatchHandler;
use App\Repository\ImportLogRepository;
use App\Service\OpenLibraryClient;
use App\Tests\Support\RequiresDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Import par lot : au-delà de cinq ISBN, le formulaire met le lot en file
 * d'attente et le worker le traite hors de la requête.
 */
final class ImportBatchTest extends WebTestCase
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
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        $this->librarian = $this->entityManager->getRepository(User::class)
            ->findOneBy(['email' => 'bibliothecaire@mediatheque.test'])
            ?? throw new \RuntimeException('Compte bibliothécaire absent : charger les fixtures.');

        $connection = $this->entityManager->getConnection();
        $this->maxLogId = (int) $connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM import_log');
        $this->maxEditionId = (int) $connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM edition');
        $this->maxWorkId = (int) $connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM work');
        $this->maxContributorId = (int) $connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM contributor');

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
        $connection->executeStatement('DELETE FROM messenger_messages');

        parent::tearDown();
    }

    public function testASmallBatchIsImportedInline(): void
    {
        $this->fakeOpenLibrary(['9780000000017', '9780000000024']);

        $this->submitImport('9780000000017'."\n".'9780000000024');

        $this->client->followRedirect();
        self::assertStringContainsString('2 ISBN traité', (string) $this->client->getResponse()->getContent());
        self::assertSame(0, $this->queuedMessages(), 'Un petit lot ne doit pas passer par la file.');
        self::assertSame(2, $this->importedSinceStart());
    }

    public function testALargeBatchIsQueuedThenHandledByTheWorker(): void
    {
        $isbns = $this->isbnBatch(6);
        $this->fakeOpenLibrary($isbns);

        $this->submitImport(implode("\n", $isbns));

        self::assertResponseRedirects('/admin/imports', 303);
        $this->client->followRedirect();
        self::assertStringContainsString('file d’attente', (string) $this->client->getResponse()->getContent());

        self::assertSame(1, $this->queuedMessages(), 'Le lot doit tenir dans un seul message.');
        self::assertSame(0, $this->importedSinceStart(), 'Rien ne doit être importé dans la requête HTTP.');

        // Le worker consomme la file : même importeur, même client simulé.
        $message = new ImportIsbnBatch($isbns, $this->librarian->getId());
        static::getContainer()->get(ImportIsbnBatchHandler::class)($message);

        self::assertSame(6, $this->importedSinceStart());

        $logs = static::getContainer()->get(ImportLogRepository::class)
            ->findBy([], ['id' => 'DESC'], 6);

        foreach ($logs as $log) {
            self::assertSame(ImportStatus::IMPORTED, $log->getStatus());
            self::assertSame($this->librarian->getEmail(), $log->getPerformedBy()?->getEmail());
        }
    }

    private function queuedMessages(): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM messenger_messages'
        );
    }

    private function importedSinceStart(): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM import_log WHERE id > ?',
            [$this->maxLogId]
        );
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

    /** @return list<string> */
    private function isbnBatch(int $count): array
    {
        $isbns = [];
        for ($i = 1; $i <= $count; ++$i) {
            $isbns[] = $this->isbn13(sprintf('97800000%04d', $i));
        }

        return $isbns;
    }

    private function isbn13(string $prefix12): string
    {
        $sum = 0;
        foreach (str_split($prefix12) as $index => $digit) {
            $sum += (int) $digit * (0 === $index % 2 ? 1 : 3);
        }

        return $prefix12.((10 - $sum % 10) % 10);
    }

    /** @param list<string> $isbns */
    private function fakeOpenLibrary(array $isbns): void
    {
        $notices = [];
        foreach ($isbns as $index => $isbn) {
            $notices[$isbn] = [
                'title' => 'Notice de test '.($index + 1),
                'authors' => [['name' => 'Autrice Test']],
                'publishers' => [['name' => 'Éditions du Test']],
                'publish_date' => '2026',
                'number_of_pages' => 200,
                'cover' => ['medium' => 'https://covers.openlibrary.org/b/id/'.$index.'-M.jpg'],
                'key' => '/books/OLBATCH'.$index,
                'works' => [['key' => '/works/OLBATCHW'.$index]],
            ];
        }

        $http = new MockHttpClient(function (string $method, string $url) use ($notices): MockResponse {
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            $isbn = str_replace('ISBN:', '', (string) ($query['bibkeys'] ?? ''));
            $payload = isset($notices[$isbn]) ? ['ISBN:'.$isbn => $notices[$isbn]] : [];

            return new MockResponse(json_encode($payload, \JSON_THROW_ON_ERROR), ['http_code' => 200]);
        });

        static::getContainer()->set(OpenLibraryClient::class, new OpenLibraryClient($http));
    }
}
