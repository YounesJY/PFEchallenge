<?php

namespace App\Controller\Admin;

use App\Repository\ReservationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/reservations')]
final class ReservationController extends AbstractController
{
    use PaginatesAdminList;

    #[Route(name: 'app_reservation_index', methods: ['GET'])]
    public function index(ReservationRepository $repository, Request $request): Response
    {
        return $this->render('admin/reservation/index.html.twig', $this->paginate($repository, $request));
    }
}
