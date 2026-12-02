<?php

namespace App\Tests\Unit;

use App\Service\OpenLibraryClient;
use App\Service\OpenLibraryUnavailableException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

final class OpenLibraryClientTest extends TestCase
{
    public function testNormalisesACompleteNotice(): void
    {
        $metadata = $this->client($this->payload())->fetch('9780140328721');

        self::assertNotNull($metadata);
        self::assertSame('Matilda', $metadata['title']);
        self::assertSame(['Roald Dahl'], $metadata['authors']);
        self::assertSame('Puffin', $metadata['publisher']);
        self::assertSame(1988, $metadata['publicationYear']);
        self::assertSame(240, $metadata['pageCount']);
        self::assertSame('/books/OL123M', $metadata['editionKey']);
        self::assertSame('/works/OL456W', $metadata['workKey']);
        self::assertSame([], $metadata['missing']);
    }

    public function testListsTheMissingFieldsOfAPartialNotice(): void
    {
        $metadata = $this->client([
            'ISBN:9780140328721' => [
                'title' => 'Matilda',
                'publish_date' => 's.d.',
            ],
        ])->fetch('9780140328721');

        self::assertNotNull($metadata);
        self::assertSame(['éditeur', 'année', 'couverture', 'auteur'], $metadata['missing']);
        self::assertNull($metadata['publisher']);
        self::assertNull($metadata['publicationYear']);
    }

    public function testReturnsNullWhenOpenLibraryHasNoNotice(): void
    {
        self::assertNull($this->client([])->fetch('9780140328721'));
    }

    public function testThrowsOnServerError(): void
    {
        $http = new MockHttpClient(new MockResponse('boom', ['http_code' => 500]));

        $this->expectException(OpenLibraryUnavailableException::class);
        (new OpenLibraryClient($http))->fetch('9780140328721');
    }

    public function testThrowsWhenTheNetworkFails(): void
    {
        $http = new MockHttpClient(static function (): never {
            throw new class('réseau indisponible') extends \RuntimeException implements TransportExceptionInterface {
            };
        });

        $this->expectException(OpenLibraryUnavailableException::class);
        (new OpenLibraryClient($http))->fetch('9780140328721');
    }

    public function testThrowsOnMalformedJson(): void
    {
        $http = new MockHttpClient(new MockResponse('{not json', ['http_code' => 200]));

        $this->expectException(OpenLibraryUnavailableException::class);
        (new OpenLibraryClient($http))->fetch('9780140328721');
    }

    /** @param array<string, mixed> $payload */
    private function client(array $payload): OpenLibraryClient
    {
        return new OpenLibraryClient(new MockHttpClient(
            new MockResponse(json_encode($payload, \JSON_THROW_ON_ERROR), ['http_code' => 200])
        ));
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'ISBN:9780140328721' => [
                'title' => 'Matilda',
                'authors' => [['name' => 'Roald Dahl']],
                'publishers' => [['name' => 'Puffin']],
                'publish_date' => '1988',
                'number_of_pages' => 240,
                'cover' => ['medium' => 'https://covers.openlibrary.org/b/id/1-M.jpg'],
                'key' => '/books/OL123M',
                'works' => [['key' => '/works/OL456W']],
            ],
        ];
    }
}
