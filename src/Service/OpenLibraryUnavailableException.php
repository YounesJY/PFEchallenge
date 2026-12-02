<?php

namespace App\Service;

/**
 * Open Library n'a pas répondu correctement (réseau, 5xx, JSON invalide).
 *
 * Distinct d'un ISBN absent : l'importeur journalise ERROR et non NOT_FOUND,
 * pour que le bibliothécaire sache qu'il peut réessayer.
 */
final class OpenLibraryUnavailableException extends \RuntimeException
{
}
