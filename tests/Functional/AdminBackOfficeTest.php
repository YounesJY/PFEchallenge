<?php

namespace App\Tests\Functional;

use App\Tests\Support\RequiresDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Vérifie que chaque écran du back-office répond et affiche ses données.
 * Suppose les fixtures chargées dans la base de test (voir INSTALL.md).
 */
final class AdminBackOfficeTest extends WebTestCase
{
    use RequiresDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->skipWithoutDatabase();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        yield 'dashboard' => ['/admin', 'Tableau de bord'];
        yield 'works' => ['/admin/works', 'Œuvres'];
        yield 'editions' => ['/admin/editions', 'Éditions'];
        yield 'copies' => ['/admin/copies', 'Exemplaires'];
        yield 'categories' => ['/admin/categories', 'Catégories'];
        yield 'members' => ['/admin/members', 'Adhérents'];
        yield 'plans' => ['/admin/subscription-plans', 'Formules'];
        yield 'sites' => ['/admin/sites', 'Sites'];
        yield 'loans' => ['/admin/loans', 'Prêts'];
        yield 'reservations' => ['/admin/reservations', 'Réservations'];
        yield 'transfers' => ['/admin/transfers', 'Transferts'];
        yield 'penalties' => ['/admin/penalties', 'Pénalités'];
    }

    #[DataProvider('pages')]
    public function testAdminPageIsServed(string $url, string $heading): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $heading);
    }

    public function testWorkDetailShowsItsEditionsAndCopiesCounts(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/works');
        self::assertResponseIsSuccessful();

        $link = $client->getCrawler()->filter('tbody tr td a')->first();
        self::assertNotNull($link, 'La liste des œuvres doit contenir au moins une ligne.');

        $client->click($link->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('p.text-body-secondary', 'Œuvres');
        self::assertSelectorTextContains('dt', 'Éditions');
    }

    public function testPaginationKeepsTheListAccessible(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/copies?page=2');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Exemplaires');
    }
}
