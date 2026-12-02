<?php

namespace App\Controller\Admin;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Work;
use App\Repository\CopyRepository;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use App\Repository\WorkRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    #[Route('/admin', name: 'app_admin_dashboard', methods: ['GET'])]
    public function index(
        LoanRepository $loanRepository,
        ReservationRepository $reservationRepository,
        CopyRepository $copyRepository,
        WorkRepository $workRepository,
        ManagerRegistry $registry,
    ): Response {
        $reservationRows = $reservationRepository->countGroupedByStatus();
        $reservationLabels = array_map(
            static fn (array $row): array => ['label' => $row['status']->label(), 'count' => $row['count']],
            $reservationRows
        );
        usort($reservationLabels, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        $copies = $registry->getRepository(Copy::class)->count([]);
        $loansLastYear = $loanRepository->countLoanedSince(new \DateTimeImmutable('-12 months'));
        $turnover = $copies > 0 ? $loansLastYear / $copies : 0.0;

        return $this->render('admin/dashboard.html.twig', [
            'cards' => [
                ['label' => 'Œuvres', 'value' => $registry->getRepository(Work::class)->count([])],
                ['label' => 'Éditions', 'value' => $registry->getRepository(Edition::class)->count([])],
                ['label' => 'Exemplaires', 'value' => $registry->getRepository(Copy::class)->count([]), 'hint' => 'Tous sites confondus'],
                ['label' => 'Adhérents', 'value' => $registry->getRepository(Member::class)->count([])],
                ['label' => 'Prêts en cours', 'value' => $registry->getRepository(Loan::class)->count(['status' => \App\Enum\LoanStatus::ACTIVE])],
                ['label' => 'Réservations actives', 'value' => $registry->getRepository(Reservation::class)->count(['status' => [\App\Enum\ReservationStatus::PENDING, \App\Enum\ReservationStatus::READY]])],
            ],
            'loansBySite' => $loanRepository->countActiveBySite(),
            'reservationsByStatus' => $reservationLabels,
            'attention' => $copyRepository->findNeedingAttention(5),
            'turnover' => [
                'loans' => $loansLastYear,
                'copies' => $copies,
                'rate' => $turnover,
            ],
            'topBorrowed' => $workRepository->findMostBorrowed(5),
            'neverBorrowed' => $workRepository->findNeverBorrowed(5),
        ]);
    }
}
