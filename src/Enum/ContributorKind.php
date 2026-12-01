<?php

namespace App\Enum;

enum ContributorKind: string
{
    case PERSON = 'PERSON';
    case ORGANIZATION = 'ORGANIZATION';

    public function label(): string
    {
        return match ($this->value) {
            'PERSON' => 'Personne',
            'ORGANIZATION' => 'Organisation',
        };
    }
}
