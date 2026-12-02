<?php

namespace App\Controller;

use App\Repository\CopyRepository;
use App\Repository\MemberRepository;
use App\Repository\SiteRepository;
use App\Repository\WorkRepository;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(
        WorkRepository $works,
        CopyRepository $copies,
        MemberRepository $members,
        SiteRepository $sites,
    ): Response {
        return $this->render('home/index.html.twig', [
            'sites' => $sites->findBy(['isActive' => true], ['name' => 'ASC']),
            'topBorrowed' => $works->findMostBorrowed(5),
            'figures' => [
                'works' => $works->count([]),
                'copies' => $copies->count([]),
                'members' => $members->count([]),
            ],
        ]);
    }

    #[Route('/health', name: 'app_health', methods: ['GET'])]
    public function health(Connection $connection): JsonResponse
    {
        try {
            $connection->executeQuery('SELECT 1');
            $database = 'ok';
        } catch (\Throwable $e) {
            $database = 'unreachable';
        }

        return $this->json([
            'status' => $database === 'ok' ? 'ok' : 'degraded',
            'database' => $database,
            'environment' => $this->getParameter('kernel.environment'),
        ]);
    }
}
