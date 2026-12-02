<?php

namespace App\MessageHandler;

use App\Message\ImportIsbnBatch;
use App\Repository\UserRepository;
use App\Service\OpenLibraryImporter;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Traite un lot en réutilisant exactement l'importeur du mode synchrone :
 * les règles (catalogue prioritaire, notices incomplètes, journal) sont les
 * mêmes, seul le moment du traitement change.
 */
#[AsMessageHandler]
final class ImportIsbnBatchHandler
{
    public function __construct(
        private readonly OpenLibraryImporter $importer,
        private readonly UserRepository $users,
    ) {
    }

    public function __invoke(ImportIsbnBatch $message): void
    {
        $user = null !== $message->requestedBy
            ? $this->users->find($message->requestedBy)
            : null;

        $this->importer->importMany(implode("\n", $message->isbns), $user);
    }
}
