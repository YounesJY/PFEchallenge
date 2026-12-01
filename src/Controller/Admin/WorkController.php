<?php

namespace App\Controller\Admin;

use App\Entity\Work;
use App\Form\WorkType;
use App\Repository\WorkRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/works')]
final class WorkController extends AbstractController
{
    use PaginatesAdminList;

    #[Route(name: 'app_work_index', methods: ['GET'])]
    public function index(WorkRepository $workRepository, Request $request): Response
    {
        return $this->render('admin/work/index.html.twig', $this->paginate($workRepository, $request));
    }

    #[Route('/new', name: 'app_work_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $work = new Work();
        $form = $this->createForm(WorkType::class, $work);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($work);
            $entityManager->flush();

            return $this->redirectToRoute('app_work_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/work/new.html.twig', [
            'item' => $work,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_work_show', methods: ['GET'])]
    public function show(Work $work): Response
    {
        return $this->render('admin/work/show.html.twig', [
            'item' => $work,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_work_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Work $work, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(WorkType::class, $work);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_work_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/work/edit.html.twig', [
            'item' => $work,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_work_delete', methods: ['POST'])]
    public function delete(Request $request, Work $work, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$work->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($work);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_work_index', [], Response::HTTP_SEE_OTHER);
    }
}
