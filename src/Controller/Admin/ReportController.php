<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ImportRun;
use App\Repository\StationRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/{_locale}/admin/reports', requirements: ['_locale' => 'pl|en'])]
#[IsGranted('ROLE_ADMIN')]
final class ReportController extends AbstractController
{
    #[Route('', name: 'admin_reports', methods: ['GET'])]
    public function index(StationRepository $stations, EntityManagerInterface $em): Response
    {
        return $this->render('admin/reports.html.twig', [
            'stationsActive' => $stations->count(['active' => true]),
            'missing' => $stations->withoutCurrentForecast(),
            'imports' => $em->getRepository(ImportRun::class)->findBy([], ['startedAt' => 'DESC', 'id' => 'DESC'], 20),
        ]);
    }

    #[Route('/forecasts.csv', name: 'admin_reports_csv', methods: ['GET'])]
    public function csv(Connection $db): StreamedResponse
    {
        return new StreamedResponse(static function () use ($db): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['station_code', 'station_name', 'country', 'forecast_utc', 'temperature_c', 'feels_like_c',
                'humidity_pct', 'pressure_hpa', 'wind_kmh', 'precipitation_mm', 'condition', 'source', 'locked'], ';', escape: '');
            $rows = $db->iterateNumeric('
                SELECT s.code, s.name, s.country, f.forecast_at, f.temperature, f.feels_like,
                       f.humidity, f.pressure, f.wind_speed, f.precipitation, f.condition, f.source, f.is_locked::int
                FROM forecast f JOIN station s ON s.id = f.station_id
                ORDER BY f.forecast_at, s.code
            ');
            foreach ($rows as $row) {
                // Kod i nazwa stacji nie mogą stać się formułą w arkuszu.
                foreach ([0, 1] as $i) {
                    if (preg_match('/^\s*[=+@-]/', $row[$i])) {
                        $row[$i] = "'".$row[$i];
                    }
                }
                fputcsv($out, $row, ';', escape: '');
            }
            fclose($out);
        }, Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="forecasts.csv"',
        ]);
    }
}
