<?php

namespace App\Enum;

enum MediaType: string
{
    case BOOK = 'BOOK';
    case COMIC = 'COMIC';
    case DVD = 'DVD';

    public function label(): string
    {
        return match ($this->value) {
            'BOOK' => 'Livre',
            'COMIC' => 'Bande dessinée',
            'DVD' => 'DVD',
        };
    }
}
