<?php

namespace App\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\Mapping\ClassMetadataFactory;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Persistence\ObjectRepository;

/**
 * ObjectManager en mémoire, sans base de données.
 *
 * Les fixtures sont volumineuses (~3 000 objets) et leur chargement réel exige
 * MySQL. Ce double permet de les exécuter en test pour vérifier qu'aucune
 * colonne obligatoire n'est laissée vide, qu'aucune chaîne ne dépasse la
 * longueur déclarée et qu'aucune contrainte d'unicité n'est violée — les trois
 * causes classiques d'échec d'un `doctrine:fixtures:load`.
 *
 * Seuls les métadonnées du vrai EntityManager sont utilisées (aucune connexion).
 */
final class InMemoryObjectManager implements ObjectManager
{
    /** @var array<int, object> */
    private array $managed = [];

    /** @var array<string, array<int, object>> */
    private array $byClass = [];

    /** @var array<int, true> */
    private array $prePersisted = [];

    /** @var array<class-string, list<string>> */
    private array $lifecycleCallbacks = [];

    private int $nextId = 1;

    public function __construct(private readonly EntityManagerInterface $metadataSource)
    {
    }

    public function persist(object $object): void
    {
        $id = spl_object_id($object);
        if (isset($this->managed[$id])) {
            return;
        }

        $this->managed[$id] = $object;
        $this->byClass[$object::class][] = $object;
        $this->invokeLifecycleCallbacks($object, 'PrePersist');
    }

    public function remove(object $object): void
    {
        unset($this->managed[spl_object_id($object)]);
    }

    public function clear(): void
    {
        $this->managed = [];
        $this->byClass = [];
    }

    public function detach(object $object): void
    {
        unset($this->managed[spl_object_id($object)]);
    }

    public function refresh(object $object): void
    {
        // Rien à rafraîchir sans base.
    }

    public function flush(): void
    {
        foreach ($this->managed as $object) {
            $this->assignIdentifier($object);
            $this->invokeLifecycleCallbacks($object, 'PreUpdate');
        }
    }

    public function find(string $className, mixed $id): ?object
    {
        foreach ($this->byClass($className) as $object) {
            if ($this->readValue($object, 'id') === $id) {
                return $object;
            }
        }

        return null;
    }

    public function getRepository(string $className): ObjectRepository
    {
        return new InMemoryRepository($this, $className);
    }

    public function getClassMetadata(string $className): ClassMetadata
    {
        return $this->metadataSource->getClassMetadata($className);
    }

    public function getMetadataFactory(): ClassMetadataFactory
    {
        return $this->metadataSource->getMetadataFactory();
    }

    public function initializeObject(object $obj): void
    {
    }

    public function isUninitializedObject(mixed $value): bool
    {
        return false;
    }

    public function contains(object $object): bool
    {
        return isset($this->managed[spl_object_id($object)]);
    }

    /**
     * Unité de travail factice : ReferenceRepository vérifie seulement si
     * l'objet est déjà connu avant d'enregistrer son identité.
     */
    public function getUnitOfWork(): object
    {
        return new class () {
            public function isInIdentityMap(object $object): bool
            {
                return false;
            }

            public function contains(object $object): bool
            {
                return false;
            }
        };
    }

    /** @return list<object> */
    public function all(?string $className = null): array
    {
        return null === $className ? array_values($this->managed) : $this->byClass($className);
    }

    /**
     * @param array<string, mixed> $criteria
     *
     * @return list<object>
     */
    public function matching(string $className, array $criteria): array
    {
        return array_values(array_filter(
            $this->byClass($className),
            function (object $object) use ($criteria): bool {
                foreach ($criteria as $field => $expected) {
                    $actual = $this->readValue($object, $field);
                    if (\is_array($expected) ? !\in_array($actual, $expected, true) : $actual !== $expected) {
                        return false;
                    }
                }

                return true;
            }
        ));
    }

    public function readValue(object $object, string $property): mixed
    {
        $reflection = new \ReflectionObject($object);
        while (!$reflection->hasProperty($property)) {
            $reflection = $reflection->getParentClass();
            if (false === $reflection) {
                return null;
            }
        }

        return $reflection->getProperty($property)->getValue($object);
    }

    /** @return list<object> */
    private function byClass(string $className): array
    {
        return $this->byClass[$className] ??= [];
    }

    private function assignIdentifier(object $object): void
    {
        $reflection = new \ReflectionObject($object);
        if (!$reflection->hasProperty('id')) {
            return;
        }

        $property = $reflection->getProperty('id');
        if (null === $property->getValue($object)) {
            $property->setValue($object, $this->nextId++);
        }
    }

    private function invokeLifecycleCallbacks(object $object, string $event): void
    {
        $class = $object::class;
        if (!isset($this->lifecycleCallbacks[$class])) {
            $methods = [];
            $reflection = new \ReflectionClass($object);
            foreach ($reflection->getMethods() as $method) {
                foreach ($method->getAttributes() as $attribute) {
                    if (str_ends_with($attribute->getName(), '\\'.$event)) {
                        $methods[] = $method->getName();
                    }
                }
            }
            $this->lifecycleCallbacks[$class] = $methods;
        }

        foreach ($this->lifecycleCallbacks[$class] as $method) {
            if ('PrePersist' === $event && isset($this->prePersisted[spl_object_id($object)])) {
                continue;
            }
            $object->{$method}();
        }

        if ('PrePersist' === $event) {
            $this->prePersisted[spl_object_id($object)] = true;
        }
    }
}
