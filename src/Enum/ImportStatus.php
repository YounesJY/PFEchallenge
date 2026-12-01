<?php

namespace App\Enum;

enum ImportStatus: string
{
    case IMPORTED = 'IMPORTED';
    case PARTIAL = 'PARTIAL';
    case CONFLICT = 'CONFLICT';
    case NOT_FOUND = 'NOT_FOUND';
    case ERROR = 'ERROR';

    public function label(): string
    {
        return match ($this->value) {
            'IMPORTED' => 'Importé',
            'PARTIAL' => 'Partiel',
            'CONFLICT' => 'Conflit',
            'NOT_FOUND' => 'Introuvable',
            'ERROR' => 'Erreur',
        };
    }
}
