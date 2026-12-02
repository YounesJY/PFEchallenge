<?php

namespace App\Tests\Unit;

use App\Service\IsbnNormalizer;
use PHPUnit\Framework\TestCase;

final class IsbnNormalizerTest extends TestCase
{
    public function testKeepsAValidIsbn13(): void
    {
        self::assertSame('9780140328721', IsbnNormalizer::toIsbn13('978-0-14-032872-1'));
        self::assertSame('9780140328721', IsbnNormalizer::toIsbn13(' 978 0 14 032872 1 '));
    }

    public function testConvertsAValidIsbn10(): void
    {
        // 0-14-032872-6 (Roald Dahl, Matilda) -> 978-0-14-032872-1
        self::assertSame('9780140328721', IsbnNormalizer::toIsbn13('0140328726'));
        self::assertSame('9782070413119', IsbnNormalizer::toIsbn13('207041311X'));
    }

    public function testRejectsAWrongCheckDigit(): void
    {
        self::assertNull(IsbnNormalizer::toIsbn13('9780140328722'));
        self::assertNull(IsbnNormalizer::toIsbn13('0140328729'));
    }

    public function testRejectsAnythingElse(): void
    {
        self::assertNull(IsbnNormalizer::toIsbn13(''));
        self::assertNull(IsbnNormalizer::toIsbn13('12345'));
        self::assertNull(IsbnNormalizer::toIsbn13('pas un isbn'));
    }

    public function testIsValidIsbn13ChecksTheChecksum(): void
    {
        self::assertTrue(IsbnNormalizer::isValidIsbn13('9780140328721'));
        self::assertFalse(IsbnNormalizer::isValidIsbn13('9780140328720'));
        self::assertFalse(IsbnNormalizer::isValidIsbn13('978014032872'));
    }
}
