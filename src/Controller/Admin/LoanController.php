<?php

namespace App\Controller\Admin;

use App\Repository\LoanRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/loans')]
final class LoanController extends AbstractController
{
    use PaginatesAdminList;

    #[Route(name: 'app_loan_index', methods: ['GET'])]
    public function index(LoanRepository $repository, Request $request): Response
    {
        return $this->render('admin/loan/index.html.twig', $this->paginate($repository, $request));
    }
}
