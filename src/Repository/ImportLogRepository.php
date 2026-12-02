<?php

namespace App\Repository;

use App\Entity\ImportLog;
use App\Enum\ImportStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ImportLog>
 */
class ImportLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ImportLog::class);
    }

    /**
     * Journal paginé, éventuellement filtré sur un statut.
     *
     * Le filtre s'applique avant le comptage : la pagination et le total
     * décrivent le sous-ensemble affiché, pas le journal entier.
     *
     * @return array{items: list<ImportLog>, total: int, page: int, pages: int}
     */
    public function paginate(?ImportStatus $status, int $page, int $perPage): array
    {
        $criteria = null === $status ? [] : ['status' => $status->value];

        $total = $this->count($criteria);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        return [
            'items' => $this->findBy($criteria, ['id' => 'DESC'], $perPage, ($page - 1) * $perPage),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    /**
     * Nombre de tentatives par statut, pour l'en-tête du journal.
     *
     * @return array<string, int>
     */
    public function countByStatus(): array
    {
        $rows = $this->createQueryBuilder('log')
            ->select('log.status AS status, COUNT(log.id) AS total')
            ->groupBy('log.status')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            // Selon la version de Doctrine, l'hydratation scalaire rend la
            // valeur stockée (chaîne) ou l'énumération elle-même.
            $status = $row['status'] instanceof ImportStatus
                ? $row['status']->value
                : (string) $row['status'];

            $counts[$status] = (int) $row['total'];
        }

        return $counts;
    }
}
