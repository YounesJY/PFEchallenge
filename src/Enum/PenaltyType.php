<?php

namespace App\Enum;

enum PenaltyType: string
{
    case LATE_RETURN = 'LATE_RETURN';
    case DAMAGED_COPY = 'DAMAGED_COPY';
    case LOST_COPY = 'LOST_COPY';
    case OTHER = 'OTHER';

    public function label(): string
    {
        return match ($this->value) {
            'LATE_RETURN' => 'Retard de retour',
            'DAMAGED_COPY' => 'Exemplaire abîmé',
            'LOST_COPY' => 'Exemplaire perdu',
            'OTHER' => 'Autre',
        };
    }
}
