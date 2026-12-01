<?php

namespace App\Enum;

enum ReservationStatus: string
{
    case PENDING = 'PENDING';
    case READY = 'READY';
    case FULFILLED = 'FULFILLED';
    case CANCELLED = 'CANCELLED';
    case EXPIRED = 'EXPIRED';

    public function label(): string
    {
        return match ($this->value) {
            'PENDING' => 'En attente',
            'READY' => 'Prêt à retirer',
            'FULFILLED' => 'Honorée',
            'CANCELLED' => 'Annulée',
            'EXPIRED' => 'Expirée',
        };
    }
}
