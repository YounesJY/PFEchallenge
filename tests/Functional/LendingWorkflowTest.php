<?php

namespace App\Tests\Functional;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Penalty;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\Work;
use App\Enum\CopyCondition;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Enum\MemberStatus;
use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Repository\SubscriptionPlanRepository;
use App\Service\DomainRuleException;
use App\Service\LoanService;
use App\Service\ReservationService;
use App\Service\ReturnService;
use App\Service\TransferService;
use App\Tests\Support\RequiresDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Parcours métier du niveau 2 sur la base de test (fixtures chargées).
 *
 * Chaque test s'exécute dans une transaction annulée à la fin : la base de
 * test reste utilisable d'une exécution à l'autre.
 */
final class LendingWorkflowTest extends KernelTestCase
{
    use RequiresDatabase;

    private EntityManagerInterface $entityManager;
    private Site $site;
    private Site $otherSite;
    private SubscriptionPlan $plan;
    private string $suffix;

    protected function setUp(): void
    {
        $this->skipWithoutDatabase();
        $this->entityManager = self::getContainer()->get('doctrine')->getManager();

        $this->site = $this->entityManager->getRepository(Site::class)->findOneBy(['code' => 'MED-CENTRE'])
            ?? throw new \RuntimeException('Fixture MED-CENTRE absente : charger les fixtures.');
        $this->otherSite = $this->entityManager->getRepository(Site::class)->findOneBy(['code' => 'MED-NORD'])
            ?? throw new \RuntimeException('Fixture MED-NORD absente : charger les fixtures.');
        $this->plan = self::getContainer()->get(SubscriptionPlanRepository::class)->findOneBy(['code' => 'ADULTE'])
            ?? throw new \RuntimeException('Formule ADULTE absente : charger les fixtures.');

        $this->suffix = bin2hex(random_bytes(4));
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $this->entityManager->rollback();
            $this->entityManager->clear();
        }

        parent::tearDown();
    }

    public function testBorrowThenReturnOffersTheCopyToTheQueue(): void
    {
        $borrower = $this->member('borrower');
        $waiting = $this->member('waiting');
        $copy = $this->copy($this->site);

        $loan = self::getContainer()->get(LoanService::class)->borrow($copy, $borrower);

        self::assertSame(LoanStatus::ACTIVE, $loan->getStatus());
        self::assertSame(CopyStatus::LOANED, $copy->getStatus());
        self::assertSame(21, (int) $loan->getLoanedAt()->diff($loan->getDueAt())->days);

        $reservation = self::getContainer()->get(ReservationService::class)
            ->reserve($waiting, $copy->getEdition()->getWork(), $this->site);
        self::assertSame(ReservationStatus::PENDING, $reservation->getStatus());

        $result = self::getContainer()->get(ReturnService::class)->giveBack($loan, CopyCondition::GOOD);

        self::assertSame(LoanStatus::RETURNED, $loan->getStatus());
        self::assertSame(0, $result['lateDays']);
        self::assertSame(ReservationStatus::READY, $reservation->getStatus());
        self::assertSame(CopyStatus::ON_HOLD, $copy->getStatus());
        self::assertSame($reservation, $result['promoted']);
        self::assertSame(Reservation::HOLD_DAYS, (int) $reservation->getReadyAt()->diff($reservation->getHoldsUntil())->days);
    }

    public function testLateReturnRecordsASuspensionAndBlocksNewLoans(): void
    {
        $member = $this->member('late');
        $copy = $this->copy($this->site);

        $loan = self::getContainer()->get(LoanService::class)->borrow($copy, $member);
        $loan->setDueAt(new \DateTimeImmutable('-10 days'));
        $this->entityManager->flush();

        $result = self::getContainer()->get(ReturnService::class)->giveBack($loan, CopyCondition::GOOD);

        self::assertSame(10, $result['lateDays']);

        $penalties = $this->entityManager->getRepository(Penalty::class)->findBy(['member' => $member]);
        self::assertCount(1, $penalties);
        self::assertSame(10, $penalties[0]->getSuspensionDays());
        self::assertSame(PenaltyStatus::ACTIVE, $penalties[0]->getStatus());

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('suspendu');
        self::getContainer()->get(LoanService::class)->borrow($this->copy($this->site), $member);
    }

    public function testRenewalIsRefusedWhenSomebodyIsWaiting(): void
    {
        $borrower = $this->member('renew');
        $waiting = $this->member('queue');
        $copy = $this->copy($this->site);

        $loan = self::getContainer()->get(LoanService::class)->borrow($copy, $borrower);
        self::getContainer()->get(ReservationService::class)
            ->reserve($waiting, $copy->getEdition()->getWork(), $this->otherSite);

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('réservation');

        self::getContainer()->get(LoanService::class)->renew($loan);
    }

    public function testQuotaOfThePlanIsEnforced(): void
    {
        $member = $this->member('quota');
        $loans = self::getContainer()->get(LoanService::class);

        for ($i = 0; $i < $this->plan->getMaxConcurrentLoans(); ++$i) {
            $loans->borrow($this->copy($this->site), $member);
        }

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('Quota de prêts atteint');

        $loans->borrow($this->copy($this->site), $member);
    }

    public function testDamagedReturnSuspendsTheMemberAndKeepsTheCopyOut(): void
    {
        $member = $this->member('damaged');
        $copy = $this->copy($this->site);

        $loan = self::getContainer()->get(LoanService::class)->borrow($copy, $member);
        $result = self::getContainer()->get(ReturnService::class)->giveBack($loan, CopyCondition::POOR);

        self::assertTrue($result['damaged']);
        self::assertSame(CopyStatus::DAMAGED, $copy->getStatus());
        self::assertSame(CopyCondition::POOR, $copy->getCondition());

        $penalties = $this->entityManager->getRepository(Penalty::class)->findBy(['member' => $member]);
        self::assertCount(1, $penalties);
        self::assertSame(PenaltyType::DAMAGED_COPY, $penalties[0]->getType());
        self::assertSame(7, $penalties[0]->getSuspensionDays());
    }

    public function testTransferMovesTheCopyAndHonoursTheReservation(): void
    {
        $waiting = $this->member('transfer');
        $copy = $this->copy($this->site);

        $reservation = self::getContainer()->get(ReservationService::class)
            ->reserve($waiting, $copy->getEdition()->getWork(), $this->otherSite);

        $transfers = self::getContainer()->get(TransferService::class);
        $transfer = $transfers->request($copy, $this->otherSite, \App\Enum\TransferReason::RESERVATION_HOLD, $reservation);

        $transfers->ship($transfer);
        self::assertSame(TransferStatus::IN_TRANSIT, $transfer->getStatus());
        self::assertSame(CopyStatus::IN_TRANSIT, $copy->getStatus());

        $transfers->receive($transfer);

        self::assertSame(TransferStatus::RECEIVED, $transfer->getStatus());
        self::assertSame($this->otherSite, $copy->getSite());
        self::assertSame(CopyStatus::ON_HOLD, $copy->getStatus());
        self::assertSame(ReservationStatus::READY, $reservation->getStatus());
    }

    public function testExpiredHoldGoesToTheNextInLine(): void
    {
        $first = $this->member('first');
        $second = $this->member('second');
        $copy = $this->copy($this->site);
        $work = $copy->getEdition()->getWork();

        $reservations = self::getContainer()->get(ReservationService::class);
        $reservationA = $reservations->reserve($first, $work, $this->site);
        $reservationB = $reservations->reserve($second, $work, $this->site);

        self::assertSame(1, $reservations->queuePosition($reservationA));
        self::assertSame(2, $reservations->queuePosition($reservationB));

        $reservations->promoteNext($work, $copy, new \DateTimeImmutable());
        self::assertSame(ReservationStatus::READY, $reservationA->getStatus());

        $reservationA->setHoldsUntil(new \DateTimeImmutable('-1 day'));
        $this->entityManager->flush();

        self::assertSame(1, $reservations->expireHolds());

        self::assertSame(ReservationStatus::EXPIRED, $reservationA->getStatus());
        self::assertSame(ReservationStatus::READY, $reservationB->getStatus());
    }

    public function testAReadyHoldIsCollectedWithItsHeldCopy(): void
    {
        $holder = $this->member('ready-owner');
        $waiting = $this->member('ready-waiting');
        $copy = $this->copy($this->site);
        $work = $copy->getEdition()?->getWork() ?? throw new \RuntimeException('Œuvre absente.');

        $loan = self::getContainer()->get(LoanService::class)->borrow($copy, $holder);
        $reservation = self::getContainer()->get(ReservationService::class)
            ->reserve($waiting, $work, $this->site);
        self::getContainer()->get(ReturnService::class)->giveBack($loan);

        self::assertSame(ReservationStatus::READY, $reservation->getStatus());
        self::assertSame(CopyStatus::ON_HOLD, $copy->getStatus());

        $collected = self::getContainer()->get(LoanService::class)->borrow($copy, $waiting);

        self::assertSame($reservation, $collected->getReservation());
        self::assertSame(ReservationStatus::FULFILLED, $reservation->getStatus());
        self::assertSame(CopyStatus::LOANED, $copy->getStatus());
    }

    public function testAReadyHoldCannotBeCollectedWithAnotherCopy(): void
    {
        $holder = $this->member('ready-holder');
        $waiting = $this->member('ready-other');
        $copy = $this->copy($this->site);
        $work = $copy->getEdition()?->getWork() ?? throw new \RuntimeException('Œuvre absente.');
        $other = $this->secondCopyOf($copy, $this->site);

        $loan = self::getContainer()->get(LoanService::class)->borrow($copy, $holder);
        self::getContainer()->get(ReservationService::class)->reserve($waiting, $work, $this->site);
        self::getContainer()->get(ReturnService::class)->giveBack($loan);

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('mis de côté');

        self::getContainer()->get(LoanService::class)->borrow($other, $waiting);
    }

    public function testAHeldCopyIsRefusedToAnotherMember(): void
    {
        $holder = $this->member('held-owner');
        $waiting = $this->member('held-waiting');
        $intruder = $this->member('held-intruder');
        $copy = $this->copy($this->site);
        $work = $copy->getEdition()?->getWork() ?? throw new \RuntimeException('Œuvre absente.');

        $loan = self::getContainer()->get(LoanService::class)->borrow($copy, $holder);
        self::getContainer()->get(ReservationService::class)->reserve($waiting, $work, $this->site);
        self::getContainer()->get(ReturnService::class)->giveBack($loan);

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('pas disponible');

        self::getContainer()->get(LoanService::class)->borrow($copy, $intruder);
    }

    private function secondCopyOf(Copy $copy, Site $site): Copy
    {
        $other = (new Copy())
            ->setInventoryCode('TEST-'.$this->suffix.'-bis-'.bin2hex(random_bytes(3)))
            ->setEdition($copy->getEdition() ?? throw new \RuntimeException('Édition absente.'))
            ->setSite($site)
            ->setOwningSite($site)
            ->setStatus(CopyStatus::AVAILABLE)
            ->setCondition(CopyCondition::GOOD);

        $this->entityManager->persist($other);
        $this->entityManager->flush();

        return $other;
    }

    public function testACopyAllocatedToATransferCannotBeLoaned(): void
    {
        $member = $this->member('ao');
        $borrower = $this->member('ab');
        $copy = $this->copy($this->site);
        $work = $copy->getEdition()?->getWork() ?? throw new \RuntimeException('Œuvre absente.');

        $reservation = self::getContainer()->get(ReservationService::class)
            ->reserve($member, $work, $this->otherSite);
        self::getContainer()->get(TransferService::class)
            ->request($copy, $this->otherSite, \App\Enum\TransferReason::RESERVATION_HOLD, $reservation);

        self::assertSame(CopyStatus::ALLOCATED, $copy->getStatus());

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('pas disponible');

        self::getContainer()->get(LoanService::class)->borrow($copy, $borrower);
    }

    public function testShipmentRefusesACopyWithAnActiveLoan(): void
    {
        $member = $this->member('sb');
        $copy = $this->copy($this->site);
        $work = $copy->getEdition()?->getWork() ?? throw new \RuntimeException('Œuvre absente.');

        $reservation = self::getContainer()->get(ReservationService::class)
            ->reserve($member, $work, $this->otherSite);
        $transfer = self::getContainer()->get(TransferService::class)
            ->request($copy, $this->otherSite, \App\Enum\TransferReason::RESERVATION_HOLD, $reservation);

        // État incohérent volontaire : l'exemplaire est prêté malgré l'allocation.
        $copy->setStatus(CopyStatus::AVAILABLE);
        $this->entityManager->flush();
        self::getContainer()->get(LoanService::class)->borrow($copy, $member);
        $copy->setStatus(CopyStatus::ALLOCATED);
        $this->entityManager->flush();

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('emprunté');

        self::getContainer()->get(TransferService::class)->ship($transfer);
    }

    public function testCancellingATransferReleasesTheCopy(): void
    {
        $member = $this->member('ct');
        $copy = $this->copy($this->site);
        $work = $copy->getEdition()?->getWork() ?? throw new \RuntimeException('Œuvre absente.');

        $reservation = self::getContainer()->get(ReservationService::class)
            ->reserve($member, $work, $this->otherSite);
        $transfers = self::getContainer()->get(TransferService::class);
        $transfer = $transfers->request($copy, $this->otherSite, \App\Enum\TransferReason::RESERVATION_HOLD, $reservation);

        $transfers->cancel($transfer);

        self::assertSame(TransferStatus::CANCELLED, $transfer->getStatus());
        self::assertSame(CopyStatus::AVAILABLE, $copy->getStatus());
    }

    public function testARemoteReservationReceivesOnlyOneTransfer(): void
    {
        $member = $this->member('one-transfer');
        $copyA = $this->copy($this->site);
        $work = $copyA->getEdition()?->getWork() ?? throw new \RuntimeException('Œuvre absente.');
        $copyB = $this->secondCopyOf($copyA, $this->site);

        $reservation = self::getContainer()->get(ReservationService::class)
            ->reserve($member, $work, $this->otherSite);

        $transfers = self::getContainer()->get(TransferService::class);
        $transfers->request($copyA, $this->otherSite, \App\Enum\TransferReason::RESERVATION_HOLD, $reservation);

        // Un second exemplaire revenu ne doit pas créer un second transfert
        // pour la même réservation : elle est déjà servie par le premier.
        $promoted = self::getContainer()->get(ReservationService::class)
            ->promoteNext($work, $copyB, new \DateTimeImmutable());

        self::assertNull($promoted);
        self::assertCount(1, $this->entityManager->getRepository(\App\Entity\Transfer::class)
            ->findBy(['reservation' => $reservation]));
        self::assertSame(CopyStatus::AVAILABLE, $copyB->getStatus());
    }

    private function member(string $tag): Member
    {
        $member = (new Member())
            ->setCardNumber('T-'.$tag.'-'.$this->suffix)
            ->setFirstName('Test')
            ->setLastName(ucfirst($tag))
            ->setEmail($tag.'.'.$this->suffix.'@example.test')
            ->setSubscriptionPlan($this->plan)
            ->setSubscriptionStartDate(new \DateTimeImmutable('-1 month'))
            ->setSubscriptionEndDate(new \DateTimeImmutable('+1 year'))
            ->setStatus(MemberStatus::ACTIVE);

        $this->entityManager->persist($member);
        $this->entityManager->flush();

        return $member;
    }

    private function copy(Site $site): Copy
    {
        static $counter = 0;
        ++$counter;

        $work = (new Work())
            ->setTitle(sprintf('Œuvre de test %s-%d', $this->suffix, $counter))
            ->setSlug(sprintf('oeuvre-test-%s-%d', $this->suffix, $counter));

        $edition = (new Edition())->setWork($work);

        $copy = (new Copy())
            ->setInventoryCode(sprintf('TEST-%s-%d', $this->suffix, $counter))
            ->setEdition($edition)
            ->setSite($site)
            ->setOwningSite($site)
            ->setStatus(CopyStatus::AVAILABLE)
            ->setCondition(CopyCondition::GOOD);

        $this->entityManager->persist($work);
        $this->entityManager->persist($edition);
        $this->entityManager->persist($copy);
        $this->entityManager->flush();

        return $copy;
    }
}
