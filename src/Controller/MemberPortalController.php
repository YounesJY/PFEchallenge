<?php

namespace App\Controller;

use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Penalty;
use App\Entity\Reservation;
use App\Enum\CancelReason;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use App\Service\DomainRuleException;
use App\Service\LoanService;
use App\Service\PenaltyService;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Espace adhérent : prêts en cours, historique, réservations et pénalités.
 * Les actions réutilisent les services métier, jamais de règle ici.
 */
#[Route('/mon-compte')]
final class MemberPortalController extends AbstractController
{
    #[Route(name: 'app_member_portal', methods: ['GET'])]
    public function index(
        LoanRepository $loans,
        ReservationRepository $reservations,
        ReservationService $reservationService,
        PenaltyService $penalties,
        EntityManagerInterface $entityManager,
    ): Response {
        $member = $this->member();
        if (null === $member) {
            return $this->redirectToRoute('app_home');
        }

        $reservationService->expireHolds();

        $activeReservations = $reservations->findActiveForMember($member);
        $positions = [];
        foreach ($activeReservations as $reservation) {
            $positions[(int) $reservation->getId()] = $reservationService->queuePosition($reservation);
        }

        return $this->render('portal/index.html.twig', [
            'member' => $member,
            'activeLoans' => $loans->findActiveForMember($member),
            'history' => $loans->findHistoryForMember($member, 10),
            'activeReservations' => $activeReservations,
            'positions' => $positions,
            'reservationHistory' => $reservations->findHistoryForMember($member, 10),
            'penalties' => $entityManager->getRepository(Penalty::class)->findBy(
                ['member' => $member],
                ['startsAt' => 'DESC'],
                10
            ),
            'suspended' => $penalties->isSuspendedAt($member, new \DateTimeImmutable()),
            'subscriptionValid' => $member->isSubscriptionValidAt(new \DateTimeImmutable()),
        ]);
    }

    #[Route('/prets/{id}/prolonger', name: 'app_member_renew_loan', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function renewLoan(Request $request, Loan $loan, LoanService $loans): Response
    {
        $member = $this->member();
        if (null === $member || $loan->getMember() !== $member) {
            throw $this->createAccessDeniedException('Ce prêt n’est pas le vôtre.');
        }

        if (!$this->isCsrfTokenValid('renew'.$loan->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_member_portal', [], Response::HTTP_SEE_OTHER);
        }

        try {
            $loans->renew($loan);
            $this->addFlash('success', sprintf(
                'Prêt prolongé jusqu’au %s.',
                $loan->getDueAt()?->format('d/m/Y') ?? '—'
            ));
        } catch (DomainRuleException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('app_member_portal', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/reservations/{id}/annuler', name: 'app_member_cancel_reservation', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancelReservation(
        Request $request,
        Reservation $reservation,
        ReservationService $reservations,
    ): Response {
        $member = $this->member();
        if (null === $member || $reservation->getMember() !== $member) {
            throw $this->createAccessDeniedException('Cette réservation n’est pas la vôtre.');
        }

        if (!$this->isCsrfTokenValid('cancel'.$reservation->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_member_portal', [], Response::HTTP_SEE_OTHER);
        }

        try {
            $reservations->cancel($reservation, CancelReason::MEMBER);
            $this->addFlash('success', 'Réservation annulée.');
        } catch (DomainRuleException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('app_member_portal', [], Response::HTTP_SEE_OTHER);
    }

    private function member(): ?Member
    {
        $member = $this->getUser()?->getMember();

        if (null === $member) {
            $this->addFlash('warning', 'Votre compte n’est rattaché à aucune fiche adhérent.');
        }

        return $member;
    }
}
