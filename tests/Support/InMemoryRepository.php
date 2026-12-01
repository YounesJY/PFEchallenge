<?php

namespace App\Tests\Support;

use Doctrine\Persistence\ObjectRepository;

/**
 * Dépôt minimal adossé à InMemoryObjectManager (findAll / findBy / findOneBy).
 */
final class InMemoryRepository implements ObjectRepository
{
    public function __construct(
        private readonly InMemoryObjectManager $objectManager,
        private readonly string $className,
    ) {
    }

    public function find(mixed $id): ?object
    {
        return $this->objectManager->find($this->className, $id);
    }

    /** @return list<object> */
    public function findAll(): array
    {
        return $this->objectManager->all($this->className);
    }

    /**
     * @param array<string, mixed> $criteria
     * @param array<string, string>|null $orderBy
     *
     * @return list<object>
     */
    public function findBy(array $criteria, ?array $orderBy = null, ?int $limit = null, ?int $offset = null): array
    {
        $matches = $this->objectManager->matching($this->className, $criteria);
        $offset ??= 0;

        return null === $limit
            ? \array_slice($matches, $offset)
            : \array_slice($matches, $offset, $limit);
    }

    /** @param array<string, mixed> $criteria */
    public function findOneBy(array $criteria): ?object
    {
        return $this->objectManager->matching($this->className, $criteria)[0] ?? null;
    }

    public function getClassName(): string
    {
        return $this->className;
    }
}
