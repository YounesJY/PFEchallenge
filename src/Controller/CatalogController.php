<?php

namespace App\Controller;

use App\Entity\Category;
use App\Entity\Site;
use App\Entity\Work;
use App\Enum\MediaType;
use App\Form\ReservationType;
use App\Repository\CategoryRepository;
use App\Repository\SiteRepository;
use App\Repository\WorkRepository;
use App\Service\DomainRuleException;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Catalogue public : consultable sans compte, réservation réservée aux
 * adhérents connectés.
 */
#[Route('/catalogue')]
final class CatalogController extends AbstractController
{
    private const PER_PAGE = 24;

    #[Route(name: 'app_catalog_index', methods: ['GET'])]
    public function index(
        Request $request,
        WorkRepository $works,
        CategoryRepository $categories,
        ReservationService $reservations,
    ): Response {
        // Expiration paresseuse : une mise de côté dépassée ne doit pas
        // immobiliser un exemplaire jusqu'à ce qu'un bibliothécaire clique.
        $reservations->expireHolds();

        $term = trim((string) $request->query->get('q', ''));
        $category = null;
        if (null !== $request->query->get('categorie')) {
            $category = $categories->find((int) $request->query->get('categorie'));
        }

        $mediaType = MediaType::tryFrom((string) $request->query->get('type', ''));

        $page = max(1, (int) $request->query->get('page', 1));
        $total = $works->countSearch($term, $category, $mediaType);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));

        $results = $works->search($term, $category, $mediaType, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        $availability = $works->countAvailableCopies(array_map(
            static fn (Work $work): int => (int) $work->getId(),
            $results
        ));

        return $this->render('catalog/index.html.twig', [
            'term' => $term,
            'category' => $category,
            'mediaType' => $mediaType,
            'categories' => $categories->findBy([], ['name' => 'ASC']),
            'mediaTypes' => MediaType::cases(),
            'works' => $results,
            'availability' => $availability,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    #[Route('/{id}', name: 'app_catalog_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(
        Work $work,
        Request $request,
        WorkRepository $works,
        SiteRepository $sites,
        ReservationService $reservations,
    ): Response {
        $reservations->expireHolds();

        $availability = $works->countAvailableCopies([(int) $work->getId()]);

        if ($request->isMethod('POST')) {
            $member = $this->getUser()?->getMember();
            if (null === $member) {
                $this->addFlash('warning', 'Connectez-vous avec un compte adhérent pour réserver.');

                return $this->redirectToRoute('app_login');
            }

            if (!$this->isCsrfTokenValid('reserve'.$work->getId(), (string) $request->request->get('_token'))) {
                $this->addFlash('danger', 'Jeton de sécurité invalide.');

                return $this->redirectToRoute('app_catalog_show', ['id' => $work->getId()], Response::HTTP_SEE_OTHER);
            }

            $pickupSite = $sites->find((int) $request->request->get('pickupSite'));
            if (null === $pickupSite) {
                $this->addFlash('danger', 'Choisissez un site de retrait.');

                return $this->redirectToRoute('app_catalog_show', ['id' => $work->getId()], Response::HTTP_SEE_OTHER);
            }

            try {
                $reservation = $reservations->reserve($member, $work, $pickupSite);
                $this->addFlash('success', sprintf(
                    'Réservation enregistrée : vous êtes %dᵉ dans la file, retrait prévu à %s.',
                    $reservations->queuePosition($reservation),
                    $pickupSite->getName() ?? '—'
                ));
            } catch (DomainRuleException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }

            return $this->redirectToRoute('app_catalog_show', ['id' => $work->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('catalog/show.html.twig', [
            'work' => $work,
            'availability' => $availability[(int) $work->getId()] ?? ['total' => 0, 'sites' => []],
            'sites' => $sites->findBy(['isActive' => true], ['name' => 'ASC']),
        ]);
    }
}
