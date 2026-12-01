<?php

namespace App\Enum;

enum CancelReason: string
{
    case MEMBER = 'MEMBER';
    case LIBRARIAN = 'LIBRARIAN';
    case HOLD_EXPIRED = 'HOLD_EXPIRED';

    public function label(): string
    {
        return match ($this->value) {
            'MEMBER' => 'Adhérent',
            'LIBRARIAN' => 'Bibliothécaire',
            'HOLD_EXPIRED' => 'Mise de côté expirée',
        };
    }
}
