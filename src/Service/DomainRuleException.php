<?php

namespace App\Service;

/**
 * Violation d'une règle métier : quota atteint, adhérent suspendu, file
 * d'attente, état incompatible. Le message est destiné à l'utilisateur.
 */
final class DomainRuleException extends \DomainException
{
}
