<?php

namespace App\Controller\Admin;

use App\Entity\SubscriptionPlan;
use App\Form\SubscriptionPlanType;
use App\Repository\SubscriptionPlanRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/subscription-plans')]
final class SubscriptionPlanController extends AbstractController
{
    use PaginatesAdminList;

    #[Route(name: 'app_subscription_plan_index', methods: ['GET'])]
    public function index(SubscriptionPlanRepository $subscriptionPlanRepository, Request $request): Response
    {
        return $this->render('admin/subscription_plan/index.html.twig', $this->paginate($subscriptionPlanRepository, $request));
    }

    #[Route('/new', name: 'app_subscription_plan_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $subscriptionPlan = new SubscriptionPlan();
        $form = $this->createForm(SubscriptionPlanType::class, $subscriptionPlan);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($subscriptionPlan);
            $entityManager->flush();

            return $this->redirectToRoute('app_subscription_plan_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/subscription_plan/new.html.twig', [
            'item' => $subscriptionPlan,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_subscription_plan_show', methods: ['GET'])]
    public function show(SubscriptionPlan $subscriptionPlan): Response
    {
        return $this->render('admin/subscription_plan/show.html.twig', [
            'item' => $subscriptionPlan,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_subscription_plan_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, SubscriptionPlan $subscriptionPlan, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(SubscriptionPlanType::class, $subscriptionPlan);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_subscription_plan_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/subscription_plan/edit.html.twig', [
            'item' => $subscriptionPlan,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_subscription_plan_delete', methods: ['POST'])]
    public function delete(Request $request, SubscriptionPlan $subscriptionPlan, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$subscriptionPlan->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($subscriptionPlan);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_subscription_plan_index', [], Response::HTTP_SEE_OTHER);
    }
}
