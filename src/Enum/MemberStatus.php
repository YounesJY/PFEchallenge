<?php

namespace App\Enum;

enum MemberStatus: string
{
    case ACTIVE = 'ACTIVE';
    case SUSPENDED = 'SUSPENDED';
    case EXPIRED = 'EXPIRED';

    public function label(): string
    {
        return match ($this->value) {
            'ACTIVE' => 'Actif',
            'SUSPENDED' => 'Suspendu',
            'EXPIRED' => 'Expiré',
        };
    }
}
