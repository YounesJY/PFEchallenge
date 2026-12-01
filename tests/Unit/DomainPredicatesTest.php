<?php

namespace App\Tests\Unit;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\Reservation;
use App\Entity\Work;
use App\Enum\CopyCondition;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Enum\ReservationStatus;
use PHPUnit\Framework\TestCase;

final class DomainPredicatesTest extends TestCase
{
    public function testSlugifyProducesStableAsciiSlugs(): void
    {
        self::assertSame('les-miserables', Work::slugify('Les Misérables'));
        self::assertSame('asterix', Work::slugify('Astérix'));
        self::assertSame('asterix-le-gaulois', Work::slugify('Astérix le Gaulois'));
        self::assertSame('oeuvre', Work::slugify('   '));
    }

    public function testCopyIsAvailableOnlyWhenAvailableAndLoanable(): void
    {
        $copy = (new Copy())
            ->setInventoryCode('C-00001')
            ->setStatus(CopyStatus::AVAILABLE)
            ->setCondition(CopyCondition::GOOD);

        self::assertTrue($copy->isAvailable());

        $copy->setStatus(CopyStatus::ON_HOLD);
        self::assertFalse($copy->isAvailable());

        $copy->setStatus(CopyStatus::AVAILABLE);
        $copy->setIsLoanable(false);
        self::assertFalse($copy->isAvailable());
    }

    public function testLoanOverdueIsDerivedNotStored(): void
    {
        $now = new \DateTimeImmutable('2026-12-01 10:00:00');
        $loan = (new Loan())
            ->setLoanedAt($now->modify('-30 days'))
            ->setDueAt($now->modify('-9 days'))
            ->setStatus(LoanStatus::ACTIVE);

        self::assertTrue($loan->isOverdueAt($now));
        self::assertSame(9, $loan->getLateDaysAt($now));

        $loan->setStatus(LoanStatus::RETURNED)->setReturnedAt($now->modify('-1 day'));
        self::assertFalse($loan->isOverdueAt($now));
        self::assertSame(0, $loan->getLateDaysAt($now));
    }

    public function testReservationHoldExpiresThreeDaysAfterReady(): void
    {
        $now = new \DateTimeImmutable('2026-12-01 10:00:00');
        $reservation = (new Reservation())
            ->setStatus(ReservationStatus::READY)
            ->setReadyAt($now->modify('-4 days'))
            ->setHoldsUntil($now->modify('-1 day'));

        self::assertTrue($reservation->isHoldExpiredAt($now));
        self::assertTrue($reservation->isActive());

        $reservation->setHoldsUntil($now->modify('+2 days'));
        self::assertFalse($reservation->isHoldExpiredAt($now));
    }

    public function testReservationTargetsAWorkNotACopy(): void
    {
        $work = (new Work())->setTitle('Dune');
        $reservation = (new Reservation())->setWork($work);

        self::assertSame($work, $reservation->getWork());
        self::assertNull($reservation->getCopy());
        self::assertSame(Reservation::HOLD_DAYS, 3);
    }
}
