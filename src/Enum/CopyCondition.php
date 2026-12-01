<?php

namespace App\Enum;

enum CopyCondition: string
{
    case NEW = 'NEW';
    case GOOD = 'GOOD';
    case WORN = 'WORN';
    case POOR = 'POOR';

    public function label(): string
    {
        return match ($this->value) {
            'NEW' => 'Neuf',
            'GOOD' => 'Bon état',
            'WORN' => 'Usé',
            'POOR' => 'Mauvais état',
        };
    }
}
