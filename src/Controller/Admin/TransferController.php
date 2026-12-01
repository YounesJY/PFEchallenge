<?php

namespace App\Controller\Admin;

use App\Repository\TransferRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/transfers')]
final class TransferController extends AbstractController
{
    use PaginatesAdminList;

    #[Route(name: 'app_transfer_index', methods: ['GET'])]
    public function index(TransferRepository $repository, Request $request): Response
    {
        return $this->render('admin/transfer/index.html.twig', $this->paginate($repository, $request));
    }
}
