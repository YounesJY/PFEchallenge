<?php

namespace App\Controller\Admin;

use App\Entity\Copy;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Enum\TransferReason;
use App\Form\TransferType;
use App\Repository\TransferRepository;
use App\Service\DomainRuleException;
use App\Service\TransferService;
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

    #[Route('/new', name: 'app_transfer_new', methods: ['GET', 'POST'])]
    public function new(Request $request, TransferService $transfers): Response
    {
        $form = $this->createForm(TransferType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Copy $copy */
            $copy = $form->get('copy')->getData();
            /** @var Site $toSite */
            $toSite = $form->get('toSite')->getData();
            /** @var TransferReason $reason */
            $reason = $form->get('reason')->getData();

            try {
                $transfers->request($copy, $toSite, $reason);
                $this->addFlash('success', sprintf(
                    'Transfert demandé : %s vers %s.',
                    (string) $copy->getInventoryCode(),
                    $toSite->getName() ?? '—'
                ));

                return $this->redirectToRoute('app_transfer_index', [], Response::HTTP_SEE_OTHER);
            } catch (DomainRuleException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('admin/transfer/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id}/ship', name: 'app_transfer_ship', methods: ['POST'])]
    public function ship(Request $request, Transfer $transfer, TransferService $transfers): Response
    {
        return $this->transition($request, $transfer, 'ship', static fn () => $transfers->ship($transfer), 'Transfert expédié.');
    }

    #[Route('/{id}/receive', name: 'app_transfer_receive', methods: ['POST'])]
    public function receive(Request $request, Transfer $transfer, TransferService $transfers): Response
    {
        return $this->transition($request, $transfer, 'receive', static fn () => $transfers->receive($transfer), 'Transfert réceptionné.');
    }

    #[Route('/{id}/cancel', name: 'app_transfer_cancel', methods: ['POST'])]
    public function cancel(Request $request, Transfer $transfer, TransferService $transfers): Response
    {
        return $this->transition($request, $transfer, 'cancel', static fn () => $transfers->cancel($transfer), 'Transfert annulé.');
    }

    private function transition(Request $request, Transfer $transfer, string $action, callable $callback, string $success): Response
    {
        if (!$this->isCsrfTokenValid($action.$transfer->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_transfer_index', [], Response::HTTP_SEE_OTHER);
        }

        try {
            $callback();
            $this->addFlash('success', $success);
        } catch (DomainRuleException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('app_transfer_index', [], Response::HTTP_SEE_OTHER);
    }
}
