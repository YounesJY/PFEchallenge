<?php

namespace App\Enum;

enum LoanStatus: string
{
    case ACTIVE = 'ACTIVE';
    case RETURNED = 'RETURNED';
    case LOST = 'LOST';

    public function label(): string
    {
        return match ($this->value) {
            'ACTIVE' => 'En cours',
            'RETURNED' => 'Rendu',
            'LOST' => 'Perdu',
        };
    }
}
