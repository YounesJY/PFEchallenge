<?php

namespace App\Controller\Admin;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Symfony\Component\HttpFoundation\Request;

/**
 * Pagination simple et homogène pour les listes du back-office.
 */
trait PaginatesAdminList
{
    private const PER_PAGE = 30;

    /**
     * @return array{items: list<object>, page: int, pages: int, total: int, perPage: int}
     */
    private function paginate(ServiceEntityRepository $repository, Request $request): array
    {
        $total = $repository->count([]);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $request->query->getInt('page', 1)), $pages);

        /** @var list<object> $items */
        $items = $repository->findBy([], ['id' => 'DESC'], self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        return [
            'items' => $items,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'perPage' => self::PER_PAGE,
        ];
    }
}
