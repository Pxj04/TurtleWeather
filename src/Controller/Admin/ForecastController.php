<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\ForecastData;
use App\Admin\ListQuery;
use App\Entity\Forecast;
use App\Enum\Country;
use App\Enum\ForecastSource;
use App\Form\ForecastFormType;
use App\Repository\ForecastRepository;
use App\Repository\StationRepository;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * CRUD prognoz w panelu administratora (WF-35).
 *  - prognoza dodana lub zmieniona ręcznie dostaje źródło „administrator”,
 *  - można ją zablokować — wtedy import z OpenWeatherMap i generator jej nie nadpiszą (WF-42),
 *  - lista ma wyszukiwanie, filtry, sortowanie i stronicowanie (WF-37),
 *  - usunięcie wymaga potwierdzenia (WF-38), każda zmiana trafia do historii (WF-39).
 */
#[Route('/{_locale}/admin/forecasts', requirements: ['_locale' => 'pl|en', 'id' => '\d+'])]
#[IsGranted('ROLE_ADMIN')]
final class ForecastController extends AbstractController
{
    private const LIST_PARAMS = ['q', 'sort', 'dir', 'page', 'country', 'station', 'source', 'locked', 'day'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ForecastRepository $forecasts,
        private readonly AuditLogger $audit,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'admin_forecasts', methods: ['GET'])]
    public function index(Request $request, StationRepository $stations): Response
    {
        $allStations = $stations->findBy([], ['country' => 'ASC', 'name' => 'ASC']);

        $list = ListQuery::fromRequest($request, array_keys(ForecastRepository::SORTABLE), 'asc', [
            'country' => array_map(static fn (Country $c) => $c->value, Country::cases()),
            'station' => array_map(static fn ($s) => (string) $s->getId(), $allStations),
            'source' => array_map(static fn (ForecastSource $s) => $s->value, ForecastSource::cases()),
            'locked' => ['yes', 'no'],
            'day' => '/^\d{4}-\d{2}-\d{2}$/',
        ]);

        return $this->render('admin/forecasts/index.html.twig', [
            'list' => $list,
            'page' => $this->forecasts->findAdminPage($list),
            'stations' => $allStations,
            'countries' => Country::cases(),
            'sources' => ForecastSource::cases(),
        ]);
    }

    #[Route('/new', name: 'admin_forecast_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $data = new ForecastData();
        // Podpowiedź: najbliższa pełna 3-godzinna pora (UTC).
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $data->forecastAt = $now->setTime((intdiv((int) $now->format('G'), 3) + 1) * 3, 0);

        $form = $this->createForm(ForecastFormType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->isFreeSlot($form, $data, null)) {
            $forecast = $data->applyTo(null);
            $this->em->persist($forecast);
            $this->em->flush(); // najpierw zapis, żeby prognoza miała id do historii
            $this->audit->log('forecast.create', 'forecast', $forecast->getId(), $this->label($forecast));
            $this->em->flush();

            $this->addFlash('success', 'admin.forecasts.flash.created');

            return $this->backToList($request);
        }

        return $this->render('admin/forecasts/form.html.twig', [
            'form' => $form,
            'forecast' => null,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id}/edit', name: 'admin_forecast_edit', methods: ['GET', 'POST'])]
    public function edit(Forecast $forecast, Request $request): Response
    {
        $data = ForecastData::fromForecast($forecast);
        $form = $this->createForm(ForecastFormType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->isFreeSlot($form, $data, $forecast)) {
            $data->applyTo($forecast);
            $this->audit->log('forecast.update', 'forecast', $forecast->getId(), $this->label($forecast), $forecast);
            $this->em->flush();

            $this->addFlash('success', 'admin.forecasts.flash.updated');

            return $this->backToList($request);
        }

        return $this->render('admin/forecasts/form.html.twig', [
            'form' => $form,
            'forecast' => $forecast,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** Szybkie blokowanie / odblokowanie prosto z listy (WF-35). */
    #[Route('/{id}/lock', name: 'admin_forecast_lock', methods: ['POST'])]
    public function toggleLock(Forecast $forecast, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('admin-forecast-'.$forecast->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'admin.error.csrf');

            return $this->backToList($request);
        }

        $lock = !$forecast->isLocked();
        $forecast->setIsLocked($lock);
        $this->audit->log($lock ? 'forecast.lock' : 'forecast.unlock', 'forecast', $forecast->getId(), $this->label($forecast));
        $this->em->flush();

        $this->addFlash('success', $lock ? 'admin.forecasts.flash.locked' : 'admin.forecasts.flash.unlocked');

        return $this->backToList($request);
    }

    #[Route('/{id}/delete', name: 'admin_forecast_delete', methods: ['POST'])]
    public function delete(Forecast $forecast, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('admin-forecast-'.$forecast->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'admin.error.csrf');

            return $this->backToList($request);
        }

        $this->audit->log('forecast.delete', 'forecast', $forecast->getId(), $this->label($forecast));
        $this->em->remove($forecast);
        $this->em->flush();

        $this->addFlash('success', 'admin.forecasts.flash.deleted');

        return $this->backToList($request);
    }

    /** Para (stacja, godzina) musi być unikalna (SRS 4.3) — zamiast błędu bazy pokazujemy komunikat pod polem. */
    private function isFreeSlot(FormInterface $form, ForecastData $data, ?Forecast $current): bool
    {
        $existing = $this->forecasts->findOneByStationAndTime($data->station, $data->forecastAt);
        if ($existing === null || $existing === $current) {
            return true;
        }

        $form->get('forecastAt')->addError(new FormError($this->translator->trans('admin.forecasts.error.duplicate')));

        return false;
    }

    private function label(Forecast $f): string
    {
        return \sprintf('%s · %s UTC', $f->getStation()->getCode(), $f->getForecastAt()->format('Y-m-d H:i'));
    }

    /** Wraca na listę z tymi samymi filtrami, sortowaniem i stroną. */
    private function backToList(Request $request): RedirectResponse
    {
        $params = array_intersect_key($request->query->all(), array_flip(self::LIST_PARAMS));

        return $this->redirectToRoute('admin_forecasts', $params, Response::HTTP_SEE_OTHER);
    }
}
