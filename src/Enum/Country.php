<?php

declare(strict_types=1);

namespace App\Enum;

enum Country: string
{
    case PL = 'PL';
    case CZ = 'CZ';
    case GR = 'GR';

    public function timezone(): string
    {
        return match ($this) {
            self::PL => 'Europe/Warsaw',
            self::CZ => 'Europe/Prague',
            self::GR => 'Europe/Athens',
        };
    }

    public function label(string $locale = 'pl'): string
    {
        return match ($this) {
            self::PL => $locale === 'en' ? 'Poland' : 'Polska',
            self::CZ => $locale === 'en' ? 'Czechia' : 'Czechy',
            self::GR => $locale === 'en' ? 'Greece' : 'Grecja',
        };
    }
}
