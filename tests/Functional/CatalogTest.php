<?php

namespace App\Tests\Functional;

use App\Entity\Copy;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Service\ReservationService;
use App\Tests\Support\RequiresDatabase;
use App\Tests\Support\TestMember;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Catalogue public : consultation sans compte, réservation avec compte.
 */
final class CatalogTest extends WebTestCase
{
    use RequiresDatabase;
    use TestMember;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private Site $site;
    private SubscriptionPlan $plan;
    private string $suffix;

    protected function setUp(): void
    {
        $this->skipWithoutDatabaseConnection();
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        $this->site = $this->site('MED-CENTRE');
        $this->plan = $this->entityManager->getRepository(SubscriptionPlan::class)
            ->findOneBy(['code' => 'ADULTE'])
            ?? throw new \RuntimeException('Formule ADULTE absente : charger les fixtures.');
        $this->suffix = bin2hex(random_bytes(4));
    }

    public function testTheCatalogueIsOpenToAnonymousVisitors(): void
    {
        $this->client->request('GET', '/catalogue');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Catalogue');
        self::assertSelectorExists('form[method="get"]');
        self::assertSelectorTextContains('form[method="get"] button', 'Chercher');
    }

    public function testSearchMatchesATitle(): void
    {
        $work = $this->workWithAvailableCopy();

        $this->client->request('GET', '/catalogue?q='.urlencode((string) $work->getTitle()));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString((string) $work->getTitle(), (string) $this->client->getResponse()->getContent());
    }

    public function testAnUnknownTermReturnsAnEmptyResultSet(): void
    {
        $this->client->request('GET', '/catalogue?q='.urlencode('zzz-aucun-document-zzz'));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString(
            'Aucune œuvre ne correspond à cette recherche',
            (string) $this->client->getResponse()->getContent()
        );
    }

    public function testTheWorkDetailListsEditionsAndCopies(): void
    {
        $work = $this->workWithAvailableCopy();

        $this->client->request('GET', '/catalogue/'.$work->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', (string) $work->getTitle());
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Éditions', $content);
        self::assertStringContainsString('Disponible', $content);
    }

    public function testAnAnonymousVisitorIsSentToTheLoginFormToReserve(): void
    {
        $work = $this->workWithAvailableCopy();

        // Aucun formulaire n'est rendu pour un visiteur : le contrôleur
        // renvoie vers la connexion avant même de vérifier le jeton.
        $this->client->request('POST', '/catalogue/'.$work->getId());

        self::assertResponseRedirects('/connexion');
    }

    public function testAMemberReservesAWorkAndJoinsTheQueue(): void
    {
        $work = $this->workWithAvailableCopy();
        $user = $this->createTestMember($this->entityManager, $this->plan, $this->site, $this->suffix);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/catalogue/'.$work->getId());

        $this->client->request('POST', '/catalogue/'.$work->getId(), [
            '_token' => $this->formToken($crawler, 'form[method="post"]'),
            'pickupSite' => (string) $this->site->getId(),
        ]);

        self::assertResponseRedirects('/catalogue/'.$work->getId(), 303);

        $this->client->followRedirect();
        self::assertStringContainsString('Réservation enregistrée', (string) $this->client->getResponse()->getContent());

        $reservation = $this->entityManager->getRepository(Reservation::class)->findOneBy(
            ['member' => $user->getMember(), 'work' => $work]
        );

        self::assertNotNull($reservation);
        self::assertSame(ReservationStatus::PENDING, $reservation->getStatus());
        self::assertSame($this->site->getId(), $reservation->getPickupSite()?->getId());

        $this->removeTestUser($user);
    }

    public function testAnExpiredHoldIsReleasedWhenTheWorkIsViewed(): void
    {
        $work = $this->freeWorkWithAvailableCopy();
        $user = $this->createTestMember($this->entityManager, $this->plan, $this->site, $this->suffix);
        $reservations = static::getContainer()->get(ReservationService::class);

        $reservation = $reservations->reserve($user->getMember(), $work, $this->site);

        $copyId = (int) $this->entityManager->getConnection()->fetchOne(
            "SELECT c.id FROM copy c
             JOIN edition e ON e.id = c.edition_id
             WHERE e.work_id = ? AND c.status = 'AVAILABLE' AND c.is_loanable = 1 AND c.site_id = ?
             LIMIT 1",
            [$work->getId(), $this->site->getId()]
        );
        $copy = $this->entityManager->find(Copy::class, $copyId);
        self::assertNotNull($copy);
        $reservations->promoteNext($work, $copy, new \DateTimeImmutable());

        self::assertSame(ReservationStatus::READY, $reservation->getStatus());
        $reservation->setHoldsUntil(new \DateTimeImmutable('-1 hour'));
        $this->entityManager->flush();

        // Une simple consultation de la fiche déclenche l'expiration paresseuse.
        $this->client->request('GET', '/catalogue/'.$work->getId());
        self::assertResponseIsSuccessful();

        $this->entityManager->clear();
        self::assertSame(
            ReservationStatus::EXPIRED,
            $this->entityManager->find(Reservation::class, $reservation->getId())?->getStatus()
        );
        self::assertSame(
            CopyStatus::AVAILABLE,
            $this->entityManager->find(Copy::class, $copy->getId())?->getStatus()
        );

        $this->removeTestUser($user);
    }

    /**
     * Œuvre libre de toute réservation active, avec un exemplaire disponible.
     */
    private function freeWorkWithAvailableCopy(): Work
    {
        $workId = (int) $this->entityManager->getConnection()->fetchOne(
            "SELECT w.id FROM work w
             JOIN edition e ON e.work_id = w.id
             JOIN copy c ON c.edition_id = e.id
             WHERE c.status = 'AVAILABLE' AND c.is_loanable = 1 AND c.site_id = ?
               AND NOT EXISTS (
                   SELECT 1 FROM reservation r
                   WHERE r.work_id = w.id AND r.status IN ('PENDING', 'READY')
               )
             ORDER BY w.id
             LIMIT 1",
            [$this->site->getId()]
        );

        return $this->entityManager->find(Work::class, $workId)
            ?? throw new \RuntimeException('Aucune œuvre libre : charger les fixtures.');
    }

    private function site(string $code): Site
    {
        return $this->entityManager->getRepository(Site::class)->findOneBy(['code' => $code])
            ?? throw new \RuntimeException(sprintf('Site %s absent : charger les fixtures.', $code));
    }

    /**
     * Une œuvre dont au moins un exemplaire est disponible sur le site de
     * retrait : la réservation est possible sans dépendre d'un tirage précis.
     */
    private function workWithAvailableCopy(): Work
    {
        $workId = $this->entityManager->getConnection()->fetchOne(
            "SELECT w.id FROM work w
             JOIN edition e ON e.work_id = w.id
             JOIN copy c ON c.edition_id = e.id
             WHERE c.status = 'AVAILABLE' AND c.is_loanable = 1 AND c.site_id = ?
             ORDER BY w.id
             LIMIT 1",
            [$this->site->getId()]
        );

        return $this->entityManager->find(Work::class, (int) $workId)
            ?? throw new \RuntimeException('Aucune œuvre disponible : charger les fixtures.');
    }
}
