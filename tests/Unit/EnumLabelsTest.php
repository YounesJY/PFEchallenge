<?php

namespace App\Tests\Unit;

use App\Enum\CancelReason;
use App\Enum\ContributorKind;
use App\Enum\CopyCondition;
use App\Enum\CopyStatus;
use App\Enum\EditionContributionRole;
use App\Enum\ImportStatus;
use App\Enum\LoanStatus;
use App\Enum\MediaType;
use App\Enum\MemberStatus;
use App\Enum\MetadataSource;
use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use App\Enum\WorkContributionRole;
use PHPUnit\Framework\TestCase;

final class EnumLabelsTest extends TestCase
{
    /**
     * Chaque cas doit avoir un libellé français non vide : le back-office et les
     * gabarits s'appuient dessus, un cas oublié doit faire échouer la CI.
     */
    public function testEveryCaseHasAFrenchLabel(): void
    {
        $enums = [
            CopyStatus::class, CopyCondition::class, LoanStatus::class,
            ReservationStatus::class, TransferStatus::class, TransferReason::class,
            MediaType::class, MemberStatus::class, ContributorKind::class,
            MetadataSource::class, WorkContributionRole::class,
            EditionContributionRole::class, PenaltyType::class,
            PenaltyStatus::class, ImportStatus::class, CancelReason::class,
        ];

        foreach ($enums as $enumClass) {
            foreach ($enumClass::cases() as $case) {
                self::assertNotSame('', trim($case->label()), $enumClass.'::'.$case->name);
            }
        }

        self::assertCount(8, CopyStatus::cases());
        self::assertCount(5, ReservationStatus::cases());
    }
}
