<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class ImportRun
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column] public readonly \DateTimeImmutable $startedAt,
        #[ORM\Column] public readonly int $stationsOk,
        #[ORM\Column] public readonly int $stationsFailed,
        #[ORM\Column] public readonly int $forecasts,
    ) {
    }
}
