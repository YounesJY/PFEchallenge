<?php

namespace App\Service;

/**
 * Normalisation et validation d'ISBN (niveau 4).
 *
 * Open Library répond en ISBN-13 : tout ISBN-10 saisi est converti, et un
 * numéro dont la clé de contrôle est fausse est refusé avant tout appel
 * réseau. L'ISBN-13 est la seule clé de rapprochement du catalogue.
 */
final class IsbnNormalizer
{
    public static function toIsbn13(string $raw): ?string
    {
        $clean = strtoupper(preg_replace('/[^0-9X]/i', '', $raw) ?? '');

        if (13 === \strlen($clean)) {
            return self::isValidIsbn13($clean) ? $clean : null;
        }

        if (10 === \strlen($clean)) {
            return self::fromIsbn10($clean);
        }

        return null;
    }

    public static function isValidIsbn13(string $isbn): bool
    {
        if (!preg_match('/^\d{13}$/', $isbn)) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 12; ++$i) {
            $sum += (int) $isbn[$i] * (0 === $i % 2 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10 === (int) $isbn[12];
    }

    private static function fromIsbn10(string $isbn10): ?string
    {
        if (!preg_match('/^\d{9}[\dX]$/', $isbn10)) {
            return null;
        }

        $sum = 0;
        for ($i = 0; $i < 10; ++$i) {
            $digit = 'X' === $isbn10[$i] ? 10 : (int) $isbn10[$i];
            $sum += $digit * (10 - $i);
        }

        if (0 !== $sum % 11) {
            return null;
        }

        $body = '978'.substr($isbn10, 0, 9);
        $sum = 0;
        for ($i = 0; $i < 12; ++$i) {
            $sum += (int) $body[$i] * (0 === $i % 2 ? 1 : 3);
        }

        return $body.((10 - $sum % 10) % 10);
    }
}
