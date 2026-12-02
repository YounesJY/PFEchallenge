<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client Open Library (niveau 4).
 *
 * On utilise l'API `jscmd=data`, qui renvoie titre, auteurs, éditeur, année,
 * couverture et clés de travail en **une seule** requête : le réseau de
 * développement est lent et l'import doit rester réactif.
 *
 * Open Library ne fait que proposer : aucune donnée locale n'est écrasée.
 */
class OpenLibraryClient
{
    private const ENDPOINT = 'https://openlibrary.org/api/books';

    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    /**
     * @return array{
     *     isbn13: string,
     *     title: string|null,
     *     subtitle: string|null,
     *     authors: list<string>,
     *     publisher: string|null,
     *     publicationYear: int|null,
     *     pageCount: int|null,
     *     coverUrl: string|null,
     *     editionKey: string|null,
     *     workKey: string|null,
     *     missing: list<string>,
     *     raw: array<string, mixed>
     * }|null
     */
    public function fetch(string $isbn13): ?array
    {
        try {
            $response = $this->httpClient->request('GET', self::ENDPOINT, [
                'query' => [
                    'bibkeys' => 'ISBN:'.$isbn13,
                    'format' => 'json',
                    'jscmd' => 'data',
                ],
                'timeout' => 10,
                'max_duration' => 15,
                'headers' => ['Accept' => 'application/json'],
            ]);

            if (200 !== $response->getStatusCode()) {
                throw new OpenLibraryUnavailableException(sprintf(
                    'Open Library a répondu avec le statut HTTP %d.',
                    $response->getStatusCode()
                ));
            }

            /** @var array<string, mixed> $payload */
            $payload = $response->toArray(false);
        } catch (OpenLibraryUnavailableException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            // Réseau coupé, DNS, 5xx, JSON invalide : indisponibilité
            // temporaire, à distinguer d'un ISBN réellement absent.
            throw new OpenLibraryUnavailableException(
                'Open Library est injoignable ou a renvoyé une réponse illisible.',
                0,
                $exception
            );
        }

        $book = $payload['ISBN:'.$isbn13] ?? null;
        if (!\is_array($book)) {
            return null;
        }

        return $this->normalise($isbn13, $book);
    }

    /**
     * @param array<string, mixed> $book
     *
     * @return array{
     *     isbn13: string,
     *     title: string|null,
     *     subtitle: string|null,
     *     authors: list<string>,
     *     publisher: string|null,
     *     publicationYear: int|null,
     *     pageCount: int|null,
     *     coverUrl: string|null,
     *     editionKey: string|null,
     *     workKey: string|null,
     *     missing: list<string>,
     *     raw: array<string, mixed>
     * }
     */
    private function normalise(string $isbn13, array $book): array
    {
        $title = $this->text($book['title'] ?? null);
        $subtitle = $this->text($book['subtitle'] ?? null);

        $authors = [];
        foreach (($book['authors'] ?? []) as $author) {
            $name = \is_array($author) ? $this->text($author['name'] ?? null) : null;
            if (null !== $name) {
                $authors[] = $name;
            }
        }

        $publisher = null;
        foreach (($book['publishers'] ?? []) as $entry) {
            $publisher = \is_array($entry) ? $this->text($entry['name'] ?? null) : null;
            if (null !== $publisher) {
                break;
            }
        }

        $publicationYear = null;
        $date = $this->text($book['publish_date'] ?? null);
        if (null !== $date && preg_match('/(1[4-9]\d{2}|20\d{2}|21\d{2})/', $date, $matches)) {
            $publicationYear = (int) $matches[1];
        }

        $pageCount = isset($book['number_of_pages']) ? (int) $book['number_of_pages'] : null;
        $coverUrl = null;
        if (\is_array($book['cover'] ?? null)) {
            $coverUrl = $this->text($book['cover']['large'] ?? $book['cover']['medium'] ?? $book['cover']['small'] ?? null);
        }

        $editionKey = $this->text($book['key'] ?? null);
        $workKey = null;
        if (\is_array($book['works'][0] ?? null)) {
            $workKey = $this->text($book['works'][0]['key'] ?? null);
        }

        $missing = [];
        if (null === $title) {
            $missing[] = 'titre';
        }
        if (null === $publisher) {
            $missing[] = 'éditeur';
        }
        if (null === $publicationYear) {
            $missing[] = 'année';
        }
        if (null === $coverUrl) {
            $missing[] = 'couverture';
        }
        if ([] === $authors) {
            $missing[] = 'auteur';
        }

        return [
            'isbn13' => $isbn13,
            'title' => $title,
            'subtitle' => $subtitle,
            'authors' => $authors,
            'publisher' => $publisher,
            'publicationYear' => $publicationYear,
            'pageCount' => $pageCount,
            'coverUrl' => $coverUrl,
            'editionKey' => $editionKey,
            'workKey' => $workKey,
            'missing' => $missing,
            'raw' => $book,
        ];
    }

    private function text(mixed $value): ?string
    {
        if (!\is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return '' === $text ? null : $text;
    }
}
