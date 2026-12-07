<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Jednostki wybrane przez użytkownika (WF-32). Gość widzi domyślne: °C i km/h (SRS 7).
 * W bazie zawsze °C i km/h — przeliczamy tylko przy wyświetlaniu.
 */
final class UnitsExtension extends AbstractExtension
{
    public function __construct(private readonly Security $security)
    {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('temp', fn (float $c): int => (int) round($this->fahrenheit() ? $c * 9 / 5 + 32 : $c)),
            new TwigFilter('wind', fn (float $kmh): int => (int) round($this->ms() ? $kmh / 3.6 : $kmh)),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('temp_unit', fn (): string => $this->fahrenheit() ? '°F' : '°C'),
            new TwigFunction('wind_unit', fn (): string => $this->ms() ? 'm/s' : 'km/h'),
        ];
    }

    private function fahrenheit(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof User && $user->getTempUnit() === 'F';
    }

    private function ms(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof User && $user->getWindUnit() === 'ms';
    }
}
