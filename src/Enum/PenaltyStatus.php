<?php

namespace App\Enum;

enum PenaltyStatus: string
{
    case ACTIVE = 'ACTIVE';
    case SERVED = 'SERVED';
    case WAIVED = 'WAIVED';

    public function label(): string
    {
        return match ($this->value) {
            'ACTIVE' => 'Active',
            'SERVED' => 'Purgée',
            'WAIVED' => 'Annulée (geste)',
        };
    }
}
