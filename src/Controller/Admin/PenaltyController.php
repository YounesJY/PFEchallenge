<?php

namespace App\Controller\Admin;

use App\Repository\PenaltyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/penalties')]
final class PenaltyController extends AbstractController
{
    use PaginatesAdminList;

    #[Route(name: 'app_penalty_index', methods: ['GET'])]
    public function index(PenaltyRepository $repository, Request $request): Response
    {
        return $this->render('admin/penalty/index.html.twig', $this->paginate($repository, $request));
    }
}
