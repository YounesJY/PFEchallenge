<?php

namespace App\Controller\Admin;

use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Work;
use App\Enum\CancelReason;
use App\Form\ReservationType;
use App\Repository\ReservationRepository;
use App\Service\DomainRuleException;
use App\Service\ReservationService;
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

    #[Route('/new', name: 'app_reservation_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ReservationService $reservations): Response
    {
        $form = $this->createForm(ReservationType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Member $member */
            $member = $form->get('member')->getData();
            /** @var Work $work */
            $work = $form->get('work')->getData();
            /** @var Site $pickupSite */
            $pickupSite = $form->get('pickupSite')->getData();
            /** @var Edition|null $edition */
            $edition = $form->get('preferredEdition')->getData();

            try {
                $reservation = $reservations->reserve($member, $work, $pickupSite, $edition);
                $this->addFlash('success', sprintf(
                    'Réservation créée pour %s : rang %d dans la file.',
                    $member->getFullName(),
                    $reservations->queuePosition($reservation)
                ));

                return $this->redirectToRoute('app_reservation_index', [], Response::HTTP_SEE_OTHER);
            } catch (DomainRuleException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('admin/reservation/new.html.twig', ['form' => $form]);
    }

    #[Route('/expire', name: 'app_reservation_expire', methods: ['POST'])]
    public function expireHolds(Request $request, ReservationService $reservations): Response
    {
        if (!$this->isCsrfTokenValid('expire-holds', (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_reservation_index', [], Response::HTTP_SEE_OTHER);
        }

        $count = $reservations->expireHolds();
        $this->addFlash(
            'success',
            0 === $count
                ? 'Aucune mise de côté expirée.'
                : sprintf('%d mise(s) de côté expirée(s), file d’attente réaffectée.', $count)
        );

        return $this->redirectToRoute('app_reservation_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/cancel', name: 'app_reservation_cancel', methods: ['POST'])]
    public function cancel(Request $request, Reservation $reservation, ReservationService $reservations): Response
    {
        if (!$this->isCsrfTokenValid('cancel'.$reservation->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_reservation_index', [], Response::HTTP_SEE_OTHER);
        }

        $reason = CancelReason::tryFrom((string) $request->request->get('reason', CancelReason::MEMBER->value))
            ?? CancelReason::MEMBER;

        try {
            $reservations->cancel($reservation, $reason);
            $this->addFlash('success', 'Réservation annulée.');
        } catch (DomainRuleException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('app_reservation_index', [], Response::HTTP_SEE_OTHER);
    }
}
