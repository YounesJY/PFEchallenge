<?php

namespace App\Tests\Functional;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\ReservationStatus;
use App\Service\LoanService;
use App\Service\ReservationService;
use App\Tests\Support\RequiresDatabase;
use App\Tests\Support\TestMember;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Espace adhérent : consultation, prolongation et annulation passent par les
 * services métier et renvoient un message clair à l'adhérent.
 */
final class MemberPortalTest extends WebTestCase
{
    use RequiresDatabase;
    use TestMember;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private Site $site;
    private SubscriptionPlan $plan;
    private string $suffix;

    /** @var list<User> */
    private array $users = [];

    /** @var list<int> */
    private array $usedCopyIds = [];

    protected function setUp(): void
    {
        $this->skipWithoutDatabaseConnection();
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        $this->site = $this->entityManager->getRepository(Site::class)->findOneBy(['code' => 'MED-CENTRE'])
            ?? throw new \RuntimeException('Site MED-CENTRE absent : charger les fixtures.');
        $this->plan = $this->entityManager->getRepository(SubscriptionPlan::class)
            ->findOneBy(['code' => 'ADULTE'])
            ?? throw new \RuntimeException('Formule ADULTE absente : charger les fixtures.');
        $this->suffix = bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach ($this->usedCopyIds as $copyId) {
            $this->entityManager->getConnection()->executeStatement(
                "UPDATE copy SET status = 'AVAILABLE' WHERE id = ?",
                [$copyId]
            );
        }

        foreach ($this->users as $user) {
            if (null !== $user->getId()) {
                $this->removeTestUser($user);
            }
        }

        parent::tearDown();
    }

    public function testThePortalListsTheMemberLoans(): void
    {
        [$user, $loan] = $this->borrow();
        $this->client->loginUser($user);

        $this->client->request('GET', '/mon-compte');

        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Mes prêts en cours', $content);
        self::assertStringContainsString((string) $loan->getCopy()?->getEdition()?->getWork()?->getTitle(), $content);
    }

    public function testAMemberRenewsALoanFromThePortal(): void
    {
        [$user, $loan] = $this->borrow();
        $dueBefore = $loan->getDueAt();
        $this->client->loginUser($user);

        $action = '/mon-compte/prets/'.$loan->getId().'/prolonger';
        $crawler = $this->client->request('GET', '/mon-compte');
        $token = $this->formToken($crawler, sprintf('form[action="%s"]', $action));

        $this->client->request('POST', $action, ['_token' => $token]);

        self::assertResponseRedirects('/mon-compte', 303);
        $this->client->followRedirect();
        self::assertStringContainsString('Prêt prolongé', (string) $this->client->getResponse()->getContent());

        $this->entityManager->clear();
        $renewed = $this->entityManager->find(Loan::class, $loan->getId());

        self::assertNotNull($renewed);
        self::assertSame(1, $renewed->getRenewCount());
        self::assertGreaterThan($dueBefore, $renewed->getDueAt());
        // Comparaison à la journée : la base stocke les DATETIME sans
        // microsecondes, que l'objet en mémoire possède encore.
        self::assertSame(
            $this->plan->getRenewalDurationDays(),
            (int) $dueBefore->setTime(0, 0)->diff($renewed->getDueAt()->setTime(0, 0))->days
        );
    }

    public function testAMemberCancelsAReservationFromThePortal(): void
    {
        $user = $this->newMember();
        $this->client->loginUser($user);

        $reservation = static::getContainer()->get(ReservationService::class)
            ->reserve($user->getMember(), $this->freeWork(), $this->site);

        $action = '/mon-compte/reservations/'.$reservation->getId().'/annuler';
        $crawler = $this->client->request('GET', '/mon-compte');
        $token = $this->formToken($crawler, sprintf('form[action="%s"]', $action));

        $this->client->request('POST', $action, ['_token' => $token]);

        self::assertResponseRedirects('/mon-compte', 303);
        $this->client->followRedirect();
        self::assertStringContainsString('Réservation annulée', (string) $this->client->getResponse()->getContent());

        $this->entityManager->clear();
        $cancelled = $this->entityManager->find(Reservation::class, $reservation->getId());

        self::assertNotNull($cancelled);
        self::assertSame(ReservationStatus::CANCELLED, $cancelled->getStatus());
    }

    public function testALoanThatIsNotYoursIsRefused(): void
    {
        [, $loan] = $this->borrow();
        $other = $this->newMember('other'.$this->suffix);
        $this->client->loginUser($other);

        $this->client->request('POST', '/mon-compte/prets/'.$loan->getId().'/prolonger', ['_token' => 'x']);

        self::assertResponseStatusCodeSame(403);

        $this->entityManager->clear();
        self::assertSame(0, $this->entityManager->find(Loan::class, $loan->getId())?->getRenewCount() ?? 0);
    }

    /**
     * @return array{User, Loan}
     */
    private function borrow(): array
    {
        $user = $this->newMember();

        $copy = $this->availableCopy();
        $this->usedCopyIds[] = (int) $copy->getId();

        return [$user, static::getContainer()->get(LoanService::class)->borrow($copy, $user->getMember())];
    }

    private function newMember(?string $suffix = null): User
    {
        $user = $this->createTestMember(
            $this->entityManager,
            $this->plan,
            $this->site,
            $suffix ?? $this->suffix
        );
        $this->users[] = $user;

        return $user;
    }

    private function availableCopy(): Copy
    {
        $copyId = $this->entityManager->getConnection()->fetchOne(
            "SELECT c.id FROM copy c
             JOIN edition e ON e.id = c.edition_id
             JOIN work w ON w.id = e.work_id
             WHERE c.status = 'AVAILABLE' AND c.is_loanable = 1 AND c.site_id = ?
               AND NOT EXISTS (
                   SELECT 1 FROM reservation r
                   WHERE r.work_id = w.id AND r.status IN ('PENDING', 'READY')
               )
             ORDER BY c.id
             LIMIT 1",
            [$this->site->getId()]
        );

        return $this->entityManager->find(Copy::class, (int) $copyId)
            ?? throw new \RuntimeException('Aucun exemplaire disponible : charger les fixtures.');
    }

    private function freeWork(): Work
    {
        $workId = $this->entityManager->getConnection()->fetchOne(
            "SELECT w.id FROM work w
             WHERE NOT EXISTS (
                 SELECT 1 FROM reservation r
                 WHERE r.work_id = w.id AND r.status IN ('PENDING', 'READY')
             )
             ORDER BY w.id
             LIMIT 1"
        );

        return $this->entityManager->find(Work::class, (int) $workId)
            ?? throw new \RuntimeException('Aucune œuvre libre : charger les fixtures.');
    }
}
