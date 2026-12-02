<?php

namespace App\Controller\Admin;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\Member;
use App\Enum\CopyCondition;
use App\Form\LoanType;
use App\Repository\LoanRepository;
use App\Service\DomainRuleException;
use App\Service\LoanService;
use App\Service\ReturnService;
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

    #[Route('/new', name: 'app_loan_new', methods: ['GET', 'POST'])]
    public function new(Request $request, LoanService $loans): Response
    {
        $form = $this->createForm(LoanType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Copy $copy */
            $copy = $form->get('copy')->getData();
            /** @var Member $member */
            $member = $form->get('member')->getData();

            try {
                $loan = $loans->borrow($copy, $member);
                $this->addFlash('success', sprintf(
                    'Prêt enregistré : %s pour %s, retour prévu le %s.',
                    (string) $copy->getInventoryCode(),
                    $member->getFullName(),
                    $loan->getDueAt()?->format('d/m/Y') ?? '—'
                ));

                return $this->redirectToRoute('app_loan_index', [], Response::HTTP_SEE_OTHER);
            } catch (DomainRuleException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('admin/loan/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id}/renew', name: 'app_loan_renew', methods: ['POST'])]
    public function renew(Request $request, Loan $loan, LoanService $loans): Response
    {
        if (!$this->isCsrfTokenValid('renew'.$loan->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide, prolongation annulée.');

            return $this->redirectToRoute('app_loan_index', [], Response::HTTP_SEE_OTHER);
        }

        try {
            $loans->renew($loan);
            $this->addFlash('success', sprintf(
                'Prêt %s prolongé jusqu’au %s.',
                (string) $loan->getCopy()?->getInventoryCode(),
                $loan->getDueAt()?->format('d/m/Y') ?? '—'
            ));
        } catch (DomainRuleException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('app_loan_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/return', name: 'app_loan_return', methods: ['POST'])]
    public function giveBack(Request $request, Loan $loan, ReturnService $returns): Response
    {
        if (!$this->isCsrfTokenValid('return'.$loan->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide, retour annulé.');

            return $this->redirectToRoute('app_loan_index', [], Response::HTTP_SEE_OTHER);
        }

        $condition = CopyCondition::tryFrom((string) $request->request->get('condition', CopyCondition::GOOD->value))
            ?? CopyCondition::GOOD;

        try {
            $result = $returns->giveBack($loan, $condition);

            $message = sprintf(
                'Retour enregistré pour %s.',
                (string) $loan->getCopy()?->getInventoryCode()
            );
            if ($result['lateDays'] > 0) {
                $message .= sprintf(' Retard de %d jour(s) : pénalité enregistrée.', $result['lateDays']);
            }
            if ($result['damaged']) {
                $message .= ' Exemplaire abîmé : suspension de 7 jours.';
            }
            if (null !== $result['promoted']) {
                $message .= sprintf(
                    ' Exemplaire mis de côté pour %s.',
                    $result['promoted']->getMember()?->getFullName() ?? 'le premier de la file'
                );
            }

            $this->addFlash('success', $message);
        } catch (DomainRuleException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('app_loan_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/lost', name: 'app_loan_lost', methods: ['POST'])]
    public function declareLost(Request $request, Loan $loan, LoanService $loans): Response
    {
        if (!$this->isCsrfTokenValid('lost'.$loan->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_loan_index', [], Response::HTTP_SEE_OTHER);
        }

        try {
            $loans->declareLost($loan);
            $this->addFlash('warning', 'Exemplaire déclaré perdu : suspension de 30 jours et montant enregistré.');
        } catch (DomainRuleException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('app_loan_index', [], Response::HTTP_SEE_OTHER);
    }
}
