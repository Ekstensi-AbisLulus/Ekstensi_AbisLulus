<?php

namespace App\Enums;

enum OrganizationType: string
{
    use HasValues;

    case Organization = 'organisasi';
    case Community = 'komunitas';

    public function label(): string
    {
        return match ($this) {
            self::Organization => 'Organisasi',
            self::Community => 'Komunitas',
        };
    }
}
