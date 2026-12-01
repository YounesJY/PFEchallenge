<?php

namespace App\Tests\Integration;

use App\DataFixtures\CatalogFixtures;
use App\DataFixtures\CirculationFixtures;
use App\DataFixtures\ReferenceFixtures;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\Transfer;
use App\Entity\Work;
use App\Tests\Support\InMemoryObjectManager;
use Doctrine\Common\DataFixtures\ReferenceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Exécute les trois jeux de fixtures hors base de données.
 *
 * Le chargement réel (`doctrine:fixtures:load`) exige MySQL ; ce test attrape
 * les erreurs de contenu qui feraient échouer la transaction : colonne NOT
 * NULL non renseignée, chaîne plus longue que la colonne, doublon sur une
 * contrainte d'unicité, identifiant manquant.
 */
final class FixturesIntegrityTest extends KernelTestCase
{
    private InMemoryObjectManager $objectManager;

    protected function setUp(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $metadataSource */
        $metadataSource = self::getContainer()->get('doctrine')->getManager();
        $this->objectManager = new InMemoryObjectManager($metadataSource);

        $references = new ReferenceRepository($this->objectManager);

        foreach ([new ReferenceFixtures(), new CatalogFixtures()] as $fixture) {
            $fixture->setReferenceRepository($references);
            $fixture->load($this->objectManager);
        }

        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get('security.user_password_hasher');
        $circulation = new CirculationFixtures($hasher);
        $circulation->setReferenceRepository($references);
        $circulation->load($this->objectManager);
    }

    public function testVolumesMatchTheDocumentedFixtures(): void
    {
        self::assertCount(2, $this->objectManager->all(Site::class));
        self::assertCount(4, $this->objectManager->all(SubscriptionPlan::class));
        self::assertCount(200, $this->objectManager->all(Member::class));
        self::assertGreaterThanOrEqual(250, \count($this->objectManager->all(Work::class)));
        self::assertGreaterThanOrEqual(350, \count($this->objectManager->all(Edition::class)));
        self::assertSame(700, \count($this->objectManager->all(Copy::class)));
        $activeLoans = array_filter(
            $this->objectManager->all(Loan::class),
            static fn (Loan $loan): bool => 'ACTIVE' === $loan->getStatus()?->value
        );
        self::assertCount(60, array_values($activeLoans));
        self::assertNotEmpty($this->objectManager->all(Reservation::class));
        self::assertNotEmpty($this->objectManager->all(Transfer::class));
    }

    public function testEveryRequiredColumnIsFilled(): void
    {
        $problems = [];

        foreach ($this->objectManager->all() as $object) {
            $metadata = $this->objectManager->getClassMetadata($object::class);

            foreach ($metadata->getFieldNames() as $field) {
                $mapping = $metadata->getFieldMapping($field);
                if ($mapping->id || $metadata->isNullable($field)) {
                    continue;
                }

                $value = $this->objectManager->readValue($object, $field);
                if (null === $value) {
                    $problems[] = \sprintf('%s::$%s est NULL', $object::class, $field);
                    continue;
                }

                if (null !== $mapping->length && \is_string($value) && mb_strlen($value) > $mapping->length) {
                    $problems[] = \sprintf(
                        '%s::$%s dépasse %d caractères (%d)',
                        $object::class,
                        $field,
                        $mapping->length,
                        mb_strlen($value)
                    );
                }
            }

            foreach ($metadata->getAssociationMappings() as $name => $mapping) {
                if (!$mapping->isToOne() || !$mapping->isOwningSide() || !property_exists($mapping, 'joinColumns')) {
                    continue;
                }

                foreach ($mapping->joinColumns as $joinColumn) {
                    if (false !== $joinColumn->nullable) {
                        continue;
                    }

                    if (null === $this->objectManager->readValue($object, $name)) {
                        $problems[] = \sprintf('%s::$%s (obligatoire) est NULL', $object::class, $name);
                    }
                }
            }
        }

        self::assertSame([], $problems, "Les fixtures produisent des lignes invalides :\n- ".implode("\n- ", $problems));
    }

    public function testUniqueConstraintsAreRespected(): void
    {
        $problems = [];

        foreach ($this->objectManager->all() as $object) {
            $metadata = $this->objectManager->getClassMetadata($object::class);
            foreach ($this->uniqueConstraints($metadata) as $name => $columns) {
                $values = [];
                $skip = false;
                foreach ($columns as $column) {
                    $value = $this->columnValue($metadata, $object, $column);
                    if (null === $value) {
                        $skip = true;
                        break;
                    }
                    $values[] = $value;
                }

                if ($skip) {
                    continue;
                }

                $key = $object::class.'|'.$name.'|'.implode('|', $values);
                if (isset($problems[$key])) {
                    $problems[$key] .= ', doublon';
                    continue;
                }
                $problems[$key] = '';
            }
        }

        $duplicates = array_keys(array_filter($problems, static fn (string $v): bool => '' !== $v));

        self::assertSame([], $duplicates, "Contraintes d'unicité violées :\n- ".implode("\n- ", $duplicates));
    }

    public function testIdentifiersAreAssigned(): void
    {
        foreach ($this->objectManager->all() as $object) {
            self::assertNotNull($this->objectManager->readValue($object, 'id'), $object::class.' sans identifiant');
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function uniqueConstraints(ClassMetadata $metadata): array
    {
        $constraints = [];

        foreach ($metadata->table['uniqueConstraints'] ?? [] as $name => $definition) {
            $constraints[$name] = $definition['columns'];
        }

        foreach ($metadata->table['indexes'] ?? [] as $name => $definition) {
            if (($definition['unique'] ?? false) === true) {
                $constraints[$name] = $definition['columns'];
            }
        }

        foreach ($metadata->getFieldNames() as $field) {
            $mapping = $metadata->getFieldMapping($field);
            if (true === $mapping->unique) {
                $constraints['uniq_field_'.$field] = [$mapping->columnName];
            }
        }

        return $constraints;
    }

    private function columnValue(ClassMetadata $metadata, object $object, string $column): ?string
    {
        foreach ($metadata->getFieldNames() as $field) {
            if ($metadata->getFieldMapping($field)->columnName === $column) {
                $value = $this->objectManager->readValue($object, $field);

                return match (true) {
                    null === $value => null,
                    $value instanceof \BackedEnum => (string) $value->value,
                    $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
                    $value instanceof \UnitEnum => $value->name,
                    default => (string) $value,
                };
            }
        }

        foreach ($metadata->getAssociationMappings() as $name => $mapping) {
            if (!$mapping->isToOne() || !$mapping->isOwningSide() || !property_exists($mapping, 'joinColumns')) {
                continue;
            }

            foreach ($mapping->joinColumns as $joinColumn) {
                if ($joinColumn->name !== $column) {
                    continue;
                }

                $related = $this->objectManager->readValue($object, $name);

                return null === $related ? null : (string) $this->objectManager->readValue($related, 'id');
            }
        }

        return null;
    }
}
