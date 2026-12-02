<?php

namespace App\Enum;

enum CopyStatus: string
{
    case AVAILABLE = 'AVAILABLE';
    case ON_HOLD = 'ON_HOLD';
    case LOANED = 'LOANED';
    case ALLOCATED = 'ALLOCATED';
    case IN_TRANSIT = 'IN_TRANSIT';
    case DAMAGED = 'DAMAGED';
    case LOST = 'LOST';
    case WITHDRAWN = 'WITHDRAWN';

    public function label(): string
    {
        return match ($this->value) {
            'AVAILABLE' => 'Disponible',
            'ON_HOLD' => 'Mis de côté',
            'LOANED' => 'Prêté',
            'ALLOCATED' => 'Transfert demandé',
            'IN_TRANSIT' => 'En transit',
            'DAMAGED' => 'Abîmé',
            'LOST' => 'Perdu',
            'WITHDRAWN' => 'Réformé',
        };
    }
}
