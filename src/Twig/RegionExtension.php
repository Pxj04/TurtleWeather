<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Polskie nazwy regionów (w bazie są angielskie nazwy z GeoNames) — te same co na mapie (map_controller.js).
 * Użycie: {{ city.region|region_name }}.
 */
final class RegionExtension extends AbstractExtension
{
    public const PL = [
        'Greater Poland' => 'wielkopolskie', 'Kujawsko-Pomorskie' => 'kujawsko-pomorskie', 'Lesser Poland' => 'małopolskie',
        'Lower Silesia' => 'dolnośląskie', 'Lublin' => 'lubelskie', 'Lubusz' => 'lubuskie', 'Mazovia' => 'mazowieckie',
        'Opole Voivodeship' => 'opolskie', 'Podlasie' => 'podlaskie', 'Pomerania' => 'pomorskie', 'Silesia' => 'śląskie',
        'Subcarpathia' => 'podkarpackie', 'Warmia-Masuria' => 'warmińsko-mazurskie', 'West Pomerania' => 'zachodniopomorskie',
        'Łódź Voivodeship' => 'łódzkie', 'Świętokrzyskie' => 'świętokrzyskie',
        'Carlsbad Region' => 'kraj karlowarski', 'Central Bohemia' => 'kraj środkowoczeski', 'Hradec Králové Region' => 'kraj hradecki',
        'Liberec Region' => 'kraj liberecki', 'Moravian-Silesian Region' => 'kraj morawsko-śląski', 'Olomouc Region' => 'kraj ołomuniecki',
        'Pardubice Region' => 'kraj pardubicki', 'Plzeň Region' => 'kraj pilzneński', 'Prague' => 'Praga',
        'South Bohemian Region' => 'kraj południowoczeski', 'South Moravian' => 'kraj południowomorawski', 'Vysocina' => 'kraj Wysoczyna',
        'Zlín' => 'kraj zliński', 'Ústí nad Labem Region' => 'kraj usteński',
        'Attica' => 'Attyka', 'Central Greece' => 'Grecja Środkowa', 'Central Macedonia' => 'Macedonia Środkowa', 'Crete' => 'Kreta',
        'East Macedonia and Thrace' => 'Macedonia Wschodnia i Tracja', 'Epirus' => 'Epir', 'Ionian Islands' => 'Wyspy Jońskie',
        'North Aegean' => 'Wyspy Egejskie Północne', 'Peloponnese' => 'Peloponez', 'South Aegean' => 'Wyspy Egejskie Południowe',
        'Thessaly' => 'Tesalia', 'West Greece' => 'Grecja Zachodnia', 'West Macedonia' => 'Macedonia Zachodnia',
    ];

    public function __construct(private readonly RequestStack $requests)
    {
    }

    public function getFilters(): array
    {
        return [new TwigFilter('region_name', fn (?string $r): string => self::label($r, $this->requests->getCurrentRequest()?->getLocale() ?? 'pl'))];
    }

    public static function label(?string $region, string $locale = 'pl'): string
    {
        return $locale === 'pl' ? (self::PL[$region] ?? (string) $region) : (string) $region;
    }
}
