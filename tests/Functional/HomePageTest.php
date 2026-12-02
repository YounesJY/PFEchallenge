<?php

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomePageTest extends WebTestCase
{
    public function testHomePageIsServed(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Rechercher dans le catalogue');
        self::assertSelectorExists('header.site-header');
        self::assertSelectorExists('form[action="/catalogue"]');
    }

    public function testHealthEndpointReportsDatabaseStatus(): void
    {
        $client = static::createClient();
        $client->request('GET', '/health');

        self::assertResponseIsSuccessful();
        $payload = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('status', $payload);
        self::assertContains($payload['database'], ['ok', 'unreachable']);
    }
}
