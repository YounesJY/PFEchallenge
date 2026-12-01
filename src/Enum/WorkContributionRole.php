<?php

namespace App\Enum;

enum WorkContributionRole: string
{
    case AUTHOR = 'AUTHOR';
    case CO_AUTHOR = 'CO_AUTHOR';
    case SCRIPTWRITER = 'SCRIPTWRITER';
    case ARTIST = 'ARTIST';
    case DIRECTOR = 'DIRECTOR';

    public function label(): string
    {
        return match ($this->value) {
            'AUTHOR' => 'Auteur',
            'CO_AUTHOR' => 'Co-auteur',
            'SCRIPTWRITER' => 'Scénariste',
            'ARTIST' => 'Dessinateur',
            'DIRECTOR' => 'Réalisateur',
        };
    }
}
