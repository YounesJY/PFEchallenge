<?php

namespace App\Tests\Support;

/**
 * Tests fonctionnels : ils ont besoin de la base `mediatheque_test`.
 *
 * Sans MySQL joignable, le test est marqué « skipped » avec un message
 * explicite plutôt que d'échouer sur une erreur de connexion, pour que
 * `tests/Unit` + `tests/Integration` restent exécutables partout.
 */
trait RequiresDatabase
{
    /**
     * Variante `KernelTestCase` : démarre le noyau puis vérifie la connexion.
     */
    private function skipWithoutDatabase(): void
    {
        static::bootKernel();

        try {
            static::getContainer()->get('doctrine')->getConnection()->executeQuery('SELECT 1');
        } catch (\Throwable $exception) {
            self::markTestSkipped('Base de test indisponible : '.$exception->getMessage());
        }
    }

    /**
     * Variante `WebTestCase` : `createClient()` refuse un noyau déjà démarré,
     * on teste donc la connexion directement avec PDO.
     */
    private function skipWithoutDatabaseConnection(): void
    {
        try {
            $url = (string) ($_ENV['DATABASE_URL'] ?? $_SERVER['DATABASE_URL'] ?? getenv('DATABASE_URL') ?: '');
            if ('' === $url) {
                throw new \RuntimeException('DATABASE_URL absente de l’environnement de test.');
            }

            $parts = parse_url($url) ?: [];
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $parts['host'] ?? 'db',
                $parts['port'] ?? 3306,
                ltrim($parts['path'] ?? '', '/')
            );

            new \PDO($dsn, $parts['user'] ?? '', $parts['pass'] ?? '', [\PDO::ATTR_TIMEOUT => 3]);
        } catch (\Throwable $exception) {
            self::markTestSkipped('Base de test indisponible : '.$exception->getMessage());
        }
    }
}
