<?php

namespace App\Enum;

enum MetadataSource: string
{
    case MANUAL = 'MANUAL';
    case OPEN_LIBRARY = 'OPEN_LIBRARY';
    case OPEN_LIBRARY_PARTIAL = 'OPEN_LIBRARY_PARTIAL';

    public function label(): string
    {
        return match ($this->value) {
            'MANUAL' => 'Saisie manuelle',
            'OPEN_LIBRARY' => 'Open Library',
            'OPEN_LIBRARY_PARTIAL' => 'Open Library (partiel)',
        };
    }
}
