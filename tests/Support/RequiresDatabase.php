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
    private function skipWithoutDatabase(): void
    {
        static::bootKernel();

        try {
            static::getContainer()->get('doctrine')->getConnection()->executeQuery('SELECT 1');
        } catch (\Throwable $exception) {
            self::markTestSkipped('Base de test indisponible : '.$exception->getMessage());
        }
    }
}
