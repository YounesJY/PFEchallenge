<?php

namespace App\Message;

/**
 * Lot d'ISBN à importer en arrière-plan.
 *
 * Seul l'identifiant de l'utilisateur est transporté : l'entité User n'est
 * pas sérialisable de façon fiable, le worker la recharge depuis la base.
 */
final readonly class ImportIsbnBatch
{
    /**
     * @param list<string> $isbns
     */
    public function __construct(
        public array $isbns,
        public ?int $requestedBy = null,
    ) {
    }
}
