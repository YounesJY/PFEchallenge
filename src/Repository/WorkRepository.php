<?php

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Work;
use App\Enum\MediaType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Work>
 */
class WorkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Work::class);
    }

    /**
     * Catalogue public : titre, auteur ou ISBN, avec filtres facultatifs.
     *
     * @return list<Work>
     */
    public function search(
        string $term = '',
        ?Category $category = null,
        ?MediaType $mediaType = null,
        int $limit = 24,
        int $offset = 0,
    ): array {
        /** @var list<Work> $works */
        $works = $this->searchQueryBuilder($term, $category, $mediaType)
            ->orderBy('w.sortTitle', 'ASC')
            ->addOrderBy('w.title', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $works;
    }

    public function countSearch(string $term = '', ?Category $category = null, ?MediaType $mediaType = null): int
    {
        return (int) $this->searchQueryBuilder($term, $category, $mediaType)
            ->select('COUNT(DISTINCT w.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Une recherche vide liste tout le catalogue ; un terme court-circuite
     * les jointures pour rester lisible dans les logs SQL.
     */
    private function searchQueryBuilder(string $term, ?Category $category, ?MediaType $mediaType): QueryBuilder
    {
        $qb = $this->createQueryBuilder('w')->select('DISTINCT w');

        $term = trim($term);
        if ('' !== $term) {
            $qb->leftJoin('w.contributions', 'wc')
                ->leftJoin('wc.contributor', 'co')
                ->leftJoin('w.editions', 'e')
                ->andWhere(
                    'w.title LIKE :term OR w.subtitle LIKE :term OR co.lastName LIKE :term'
                    .' OR co.firstName LIKE :term OR e.isbn13 = :isbn OR e.isbn10 = :isbn'
                )
                ->setParameter('term', '%'.$term.'%')
                ->setParameter('isbn', $term);
        }

        if (null !== $category) {
            $qb->andWhere('w.category = :category')->setParameter('category', $category);
        }

        if (null !== $mediaType) {
            $qb->andWhere('w.mediaType = :mediaType')->setParameter('mediaType', $mediaType->value);
        }

        return $qb;
    }

    /**
     * Palmarès des prêts : nombre de prêts par œuvre (tous exemplaires confondus).
     *
     * @return list<array{work: Work, loans: int}>
     */
    public function findMostBorrowed(int $limit = 5): array
    {
        /** @var list<array{work: Work, loans: int|string}> $rows */
        $rows = $this->createQueryBuilder('w')
            ->select('w AS work', 'COUNT(l.id) AS loans')
            ->join('w.editions', 'e')
            ->join('e.copies', 'c')
            ->join('c.loans', 'l')
            ->groupBy('w.id')
            ->orderBy('loans', 'DESC')
            ->addOrderBy('w.title', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return array_map(
            static fn (array $row): array => ['work' => $row['work'], 'loans' => (int) $row['loans']],
            $rows
        );
    }

    /**
     * Œuvres jamais empruntées : premier levier de désherbage / réassort.
     *
     * @return list<Work>
     */
    public function findNeverBorrowed(int $limit = 5): array
    {
        /** @var list<Work> $works */
        $works = $this->createQueryBuilder('w')
            ->leftJoin('w.editions', 'e')
            ->leftJoin('e.copies', 'c')
            ->leftJoin('c.loans', 'l')
            ->andWhere('c.id IS NOT NULL')
            ->groupBy('w.id')
            ->having('COUNT(l.id) = 0')
            ->orderBy('w.sortTitle', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $works;
    }

    /**
     * Exemplaires disponibles par œuvre et par site, pour la page catalogue.
     *
     * @param list<int> $workIds
     *
     * @return array<int, array{total: int, sites: array<string, int>}>
     */
    public function countAvailableCopies(array $workIds): array
    {
        if ([] === $workIds) {
            return [];
        }

        /** @var list<array{workId: int|string, site: string, total: int|string}> $rows */
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(e.work) AS workId', 's.code AS site', 'COUNT(c.id) AS total')
            ->from(\App\Entity\Copy::class, 'c')
            ->join('c.edition', 'e')
            ->join('c.site', 's')
            ->where('e.work IN (:workIds)')
            ->andWhere('c.status = :status')
            ->andWhere('c.isLoanable = true')
            ->setParameter('workIds', $workIds)
            ->setParameter('status', \App\Enum\CopyStatus::AVAILABLE->value)
            ->groupBy('e.work')
            ->addGroupBy('s.code')
            ->getQuery()
            ->getArrayResult();

        $availability = [];
        foreach ($rows as $row) {
            $workId = (int) $row['workId'];
            $availability[$workId] ??= ['total' => 0, 'sites' => []];
            $availability[$workId]['sites'][(string) $row['site']] = (int) $row['total'];
            $availability[$workId]['total'] += (int) $row['total'];
        }

        return $availability;
    }
}
