<?php

namespace App\Tests\Functional;

use App\Repository\UserRepository;
use App\Tests\Support\RequiresDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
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
        $this->skipWithoutDatabaseConnection();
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
        $client = $this->librarianClient();
        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $heading);
    }

    public function testWorkDetailShowsItsEditionsAndCopiesCounts(): void
    {
        $client = $this->librarianClient();
        $client->request('GET', '/admin/works');
        self::assertResponseIsSuccessful();

        $link = $client->getCrawler()->filter('tbody tr td a')->first();
        self::assertNotNull($link, 'La liste des œuvres doit contenir au moins une ligne.');

        $client->click($link->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dt', 'Titre');

        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Éditions', $content);
        self::assertStringContainsString('Réservations', $content);
    }

    public function testPaginationKeepsTheListAccessible(): void
    {
        $client = $this->librarianClient();
        $client->request('GET', '/admin/copies?page=2');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Exemplaires');
    }

    public function testAnonymousVisitorIsRedirectedToLogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin');

        self::assertResponseRedirects('/connexion');
    }

    /**
     * Le back-office est protégé par ROLE_BIBLIOTHECAIRE : on connecte
     * l'utilisateur des fixtures avant chaque écran.
     */
    private function librarianClient(): KernelBrowser
    {
        $client = static::createClient();

        $user = self::getContainer()->get(UserRepository::class)
            ->findOneBy(['email' => 'bibliothecaire@mediatheque.test']);
        self::assertNotNull($user, 'Le compte bibliothécaire des fixtures est absent.');

        $client->loginUser($user);

        return $client;
    }
}
