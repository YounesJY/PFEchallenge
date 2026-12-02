<?php

namespace App\Tests\Unit;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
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
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use App\Service\DomainRuleException;
use App\Service\LoanService;
use App\Service\PenaltyService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * Règles du niveau 2 sans base de données : quotas, suspension, prolongation
 * bloquée par la file d'attente.
 */
#[AllowMockObjectsWithoutExpectations]
final class LoanServiceTest extends TestCase
{
    private const NOW = '2026-12-02 10:00:00';

    public function testBorrowSetsDueDateFromThePlanAndMarksTheCopyAsLoaned(): void
    {
        $service = $this->service(activeLoans: 0);
        $copy = $this->copy();

        $loan = $service->borrow($copy, $this->member(), null, $this->now());

        self::assertSame(LoanStatus::ACTIVE, $loan->getStatus());
        self::assertSame('2026-12-23 10:00:00', $loan->getDueAt()?->format('Y-m-d H:i:s'));
        self::assertSame(CopyStatus::LOANED, $copy->getStatus());
    }

    public function testBorrowRefusesWhenThePlanQuotaIsReached(): void
    {
        $service = $this->service(activeLoans: 5);

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('Quota de prêts atteint');

        $service->borrow($this->copy(), $this->member(), null, $this->now());
    }

    public function testBorrowRefusesASuspendedMember(): void
    {
        $member = $this->member();
        $this->attachPenalty($member);

        $service = $this->service(activeLoans: 0);

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('suspendu');

        $service->borrow($this->copy(), $member, null, $this->now());
    }

    public function testBorrowRefusesAnExpiredSubscription(): void
    {
        $member = $this->member()->setSubscriptionEndDate($this->now()->modify('-1 day'));
        $service = $this->service(activeLoans: 0);

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('abonnement');

        $service->borrow($this->copy(), $member, null, $this->now());
    }

    public function testBorrowRefusesAnUnavailableCopy(): void
    {
        $copy = $this->copy()->setStatus(CopyStatus::ON_HOLD);
        $service = $this->service(activeLoans: 0);

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('pas disponible');

        $service->borrow($copy, $this->member(), null, $this->now());
    }

    public function testRenewIsBlockedWhenAReservationIsWaiting(): void
    {
        $reservations = $this->createMock(ReservationRepository::class);
        $reservations->method('hasPendingOrReadyForWork')->willReturn(true);
        $service = $this->service(activeLoans: 0, reservations: $reservations);

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('réservation');

        $service->renew($this->loan(), $this->now());
    }

    public function testRenewIsBlockedAfterThePlanMaximum(): void
    {
        $service = $this->service(activeLoans: 0);
        $loan = $this->loan()->setRenewCount(1);

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('prolongations');

        $service->renew($loan, $this->now());
    }

    public function testRenewExtendsTheDueDateAndCountsTheRenewal(): void
    {
        $service = $this->service(activeLoans: 0);
        $loan = $this->loan();

        $service->renew($loan, $this->now());

        self::assertSame(1, $loan->getRenewCount());
        self::assertSame('2026-12-30 10:00:00', $loan->getDueAt()?->format('Y-m-d H:i:s'));
    }

    public function testBorrowHonoursAReadyReservationWithItsHeldCopy(): void
    {
        $copy = $this->copy();
        $copy->setStatus(CopyStatus::ON_HOLD);
        $reservation = (new Reservation())
            ->setStatus(ReservationStatus::READY)
            ->setCopy($copy)
            ->setRequestedAt($this->now()->modify('-2 days'));

        $reservations = $this->createMock(ReservationRepository::class);
        $reservations->method('findReadyForMemberAndWork')->willReturn($reservation);
        $service = $this->service(activeLoans: 0, reservations: $reservations);

        $loan = $service->borrow($copy, $this->member(), null, $this->now());

        self::assertSame($reservation, $loan->getReservation());
        self::assertSame(ReservationStatus::FULFILLED, $reservation->getStatus());
        self::assertSame($copy, $reservation->getCopy());
    }

    private function service(
        int $activeLoans,
        ?PenaltyService $penalties = null,
        ?ReservationRepository $reservations = null,
    ): LoanService {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static fn (callable $callback): mixed => $callback()
        );

        $loans = $this->createMock(LoanRepository::class);
        $loans->method('countActiveForMember')->willReturn($activeLoans);
        $loans->method('findActiveForCopy')->willReturn(null);
        $loans->method('hasActiveForWork')->willReturn(false);

        if (null === $reservations) {
            $reservations = $this->createMock(ReservationRepository::class);
            $reservations->method('hasPendingOrReadyForWork')->willReturn(false);
            $reservations->method('findReadyForMemberAndWork')->willReturn(null);
        }

        $penalties ??= new PenaltyService($entityManager);

        return new LoanService($entityManager, $loans, $reservations, $penalties);
    }

    /**
     * Penalty::setMember() ne tient pas la collection à jour (c'est Doctrine
     * qui la charge depuis la base) : le test l'alimente explicitement.
     */
    private function attachPenalty(Member $member): void
    {
        $penalty = (new Penalty())
            ->setMember($member)
            ->setType(PenaltyType::LATE_RETURN)
            ->setSuspensionDays(7)
            ->setAmount('1.05')
            ->setStartsAt($this->now()->modify('-1 day'))
            ->setEndsAt($this->now()->modify('+6 days'))
            ->setStatus(PenaltyStatus::ACTIVE);

        $property = new \ReflectionProperty(Member::class, 'penalties');
        $collection = $property->getValue($member);
        \assert($collection instanceof \Doctrine\Common\Collections\Collection);
        $collection->add($penalty);
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::NOW);
    }

    private function plan(): SubscriptionPlan
    {
        return (new SubscriptionPlan())
            ->setCode('ADULTE')
            ->setName('Adulte')
            ->setMaxConcurrentLoans(5)
            ->setLoanDurationDays(21)
            ->setMaxRenewals(1)
            ->setRenewalDurationDays(14)
            ->setMaxConcurrentReservations(3)
            ->setAnnualFee('25.00');
    }

    private function member(): Member
    {
        return (new Member())
            ->setCardNumber('ADH-00001')
            ->setFirstName('Camille')
            ->setLastName('Martin')
            ->setEmail('camille.martin@example.test')
            ->setSubscriptionPlan($this->plan())
            ->setSubscriptionStartDate($this->now()->modify('-6 months'))
            ->setSubscriptionEndDate($this->now()->modify('+6 months'))
            ->setStatus(MemberStatus::ACTIVE);
    }

    private function copy(): Copy
    {
        $site = $this->site();

        return (new Copy())
            ->setInventoryCode('EX-00001')
            ->setEdition((new Edition())->setWork((new Work())->setTitle('Dune')->setSlug('dune')))
            ->setSite($site)
            ->setOwningSite($site)
            ->setStatus(CopyStatus::AVAILABLE)
            ->setCondition(CopyCondition::GOOD);
    }

    private function site(): Site
    {
        return (new Site())->setCode('MED-CENTRE')->setName('Médiathèque du Centre');
    }

    private function loan(): Loan
    {
        $copy = $this->copy();

        return (new Loan())
            ->setCopy($copy)
            ->setMember($this->member())
            ->setSite($copy->getSite())
            ->setLoanedAt($this->now()->modify('-7 days'))
            ->setDueAt($this->now()->modify('+14 days'))
            ->setStatus(LoanStatus::ACTIVE);
    }
}
