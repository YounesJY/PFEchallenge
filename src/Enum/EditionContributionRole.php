<?php

namespace App\Enum;

enum EditionContributionRole: string
{
    case TRANSLATOR = 'TRANSLATOR';
    case ILLUSTRATOR = 'ILLUSTRATOR';
    case PREFACER = 'PREFACER';
    case POSTFACER = 'POSTFACER';
    case NARRATOR = 'NARRATOR';
    case EDITOR_SCIENTIFIC = 'EDITOR_SCIENTIFIC';

    public function label(): string
    {
        return match ($this->value) {
            'TRANSLATOR' => 'Traducteur',
            'ILLUSTRATOR' => 'Illustrateur',
            'PREFACER' => 'Préfacier',
            'POSTFACER' => 'Postfacier',
            'NARRATOR' => 'Narrateur',
            'EDITOR_SCIENTIFIC' => 'Éditeur scientifique',
        };
    }
}
