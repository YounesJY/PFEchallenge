<?php

namespace App\Controller\Admin;

use App\Enum\ImportStatus;
use App\Form\ImportRequestType;
use App\Repository\ImportLogRepository;
use App\Service\OpenLibraryImporter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/imports')]
final class ImportController extends AbstractController
{
    use PaginatesAdminList;

    #[Route(name: 'app_import_index', methods: ['GET'])]
    public function index(ImportLogRepository $repository, Request $request): Response
    {
        $status = ImportStatus::tryFrom((string) $request->query->get('statut', ''));
        $result = $repository->paginate($status, $request->query->getInt('page', 1), self::PER_PAGE);

        $counts = $repository->countByStatus();

        return $this->render('admin/import/index.html.twig', $result + [
            'status' => $status,
            'statuses' => ImportStatus::cases(),
            'counts' => $counts,
            'allTotal' => array_sum($counts),
            'perPage' => self::PER_PAGE,
        ]);
    }

    #[Route('/new', name: 'app_import_new', methods: ['GET', 'POST'])]
    public function new(Request $request, OpenLibraryImporter $importer): Response
    {
        $form = $this->createForm(ImportRequestType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $logs = $importer->importMany((string) $form->get('isbns')->getData(), $this->getUser());

            $counts = [];
            foreach ($logs as $log) {
                $counts[$log->getStatus()->value] = ($counts[$log->getStatus()->value] ?? 0) + 1;
            }

            $summary = [];
            foreach ($counts as $status => $count) {
                $summary[] = sprintf('%d %s', $count, ImportStatus::from($status)->label());
            }

            $this->addFlash(
                0 === \count(array_filter($logs, static fn ($log): bool => ImportStatus::ERROR === $log->getStatus()))
                    ? 'success'
                    : 'warning',
                [] === $summary
                    ? 'Aucun ISBN fourni.'
                    : sprintf('%d ISBN traité(s) : %s.', \count($logs), implode(', ', $summary))
            );

            return $this->redirectToRoute('app_import_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/import/new.html.twig', ['form' => $form]);
    }
}
