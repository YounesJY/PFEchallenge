<?php

namespace App\Enum;

enum TransferStatus: string
{
    case REQUESTED = 'REQUESTED';
    case IN_TRANSIT = 'IN_TRANSIT';
    case RECEIVED = 'RECEIVED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this->value) {
            'REQUESTED' => 'Demandé',
            'IN_TRANSIT' => 'En transit',
            'RECEIVED' => 'Reçu',
            'CANCELLED' => 'Annulé',
        };
    }
}
