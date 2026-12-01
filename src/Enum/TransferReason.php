<?php

namespace App\Enum;

enum TransferReason: string
{
    case RESERVATION_HOLD = 'RESERVATION_HOLD';
    case REBALANCING = 'REBALANCING';
    case MEMBER_REQUEST = 'MEMBER_REQUEST';
    case RETURN_TO_OWNER = 'RETURN_TO_OWNER';

    public function label(): string
    {
        return match ($this->value) {
            'RESERVATION_HOLD' => 'Mise de côté',
            'REBALANCING' => 'Rééquilibrage',
            'MEMBER_REQUEST' => 'Demande d’adhérent',
            'RETURN_TO_OWNER' => 'Retour au propriétaire',
        };
    }
}
