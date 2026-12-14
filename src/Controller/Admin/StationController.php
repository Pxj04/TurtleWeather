<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\ListQuery;
use App\Entity\Station;
use App\Enum\Country;
use App\Form\StationFormType;
use App\Repository\CityRepository;
use App\Repository\StationRepository;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * CRUD stacji pomiarowych w panelu administratora (WF-34).
 * Przypisanie stacji do miejscowości (WF-10–12) jest liczone na bieżąco z aktywnych stacji
 * (WeatherInterpolator), więc dodanie, zmiana, wyłączenie lub usunięcie stacji działa od razu.
 */
#[Route('/{_locale}/admin/stations', name: 'admin_station', requirements: ['_locale' => 'pl|en', 'id' => '\d+'])]
#[IsGranted('ROLE_ADMIN')]
final class StationController extends AbstractController
{
    private const LIST_PARAMS = ['q', 'sort', 'dir', 'page', 'country', 'active'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StationRepository $stations,
        private readonly AuditLogger $audit,
    ) {
    }

    #[Route('', name: '_list', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $list = ListQuery::fromRequest($request, array_keys(StationRepository::SORTABLE), 'asc', [
            'country' => array_map(static fn (Country $c) => $c->value, Country::cases()),
            'active' => ['yes', 'no'],
        ]);

        return $this->render('admin/stations/index.html.twig', [
            'list' => $list,
            'page' => $this->stations->findAdminPage($list),
            'countries' => Country::cases(),
        ]);
    }

    #[Route('/new', name: '_new', methods: ['GET', 'POST'])]
    public function new(Request $request, CityRepository $cities): Response
    {
        $station = new Station();
        $form = $this->createForm(StationFormType::class, $station);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($station);
            $this->em->flush();
            $this->audit->log('station.create', 'station', $station->getId(), $this->label($station));
            $this->em->flush();
            $this->addFlash('success', 'admin.stations.flash.created');

            return $this->backToList($request);
        }

        return $this->renderForm($form, null, $cities);
    }

    #[Route('/{id}/edit', name: '_edit', methods: ['GET', 'POST'])]
    public function edit(Station $station, Request $request, CityRepository $cities): Response
    {
        $form = $this->createForm(StationFormType::class, $station);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->audit->log('station.update', 'station', $station->getId(), $this->label($station), $station);
            $this->em->flush();
            $this->addFlash('success', 'admin.stations.flash.updated');

            return $this->backToList($request);
        }

        return $this->renderForm($form, $station, $cities);
    }

    /** Szybkie włączanie / wyłączanie stacji z listy. */
    #[Route('/{id}/toggle', name: '_toggle', methods: ['POST'])]
    public function toggle(Station $station, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('admin-station-'.$station->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'admin.error.csrf');

            return $this->backToList($request);
        }

        $active = !$station->isActive();
        $station->setActive($active);
        $this->audit->log($active ? 'station.activate' : 'station.deactivate', 'station', $station->getId(), $this->label($station));
        $this->em->flush();
        $this->addFlash('success', $active ? 'admin.stations.flash.activated' : 'admin.stations.flash.deactivated');

        return $this->backToList($request);
    }

    #[Route('/{id}/delete', name: '_delete', methods: ['POST'])]
    public function delete(Station $station, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('admin-station-'.$station->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'admin.error.csrf');

            return $this->backToList($request);
        }

        // Prognozy tej stacji usuwa baza (ON DELETE CASCADE).
        $this->audit->log('station.delete', 'station', $station->getId(), $this->label($station));
        $this->em->remove($station);
        $this->em->flush();
        $this->addFlash('success', 'admin.stations.flash.deleted');

        return $this->backToList($request);
    }

    private function renderForm(FormInterface $form, ?Station $station, CityRepository $cities): Response
    {
        return $this->render('admin/stations/form.html.twig', [
            'form' => $form,
            'station' => $station,
            'regions' => $cities->regions(),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function label(Station $s): string
    {
        return \sprintf('%s · %s', $s->getCode(), $s->getName());
    }

    private function backToList(Request $request): RedirectResponse
    {
        $params = array_intersect_key($request->query->all(), array_flip(self::LIST_PARAMS));

        return $this->redirectToRoute('admin_station_list', $params, Response::HTTP_SEE_OTHER);
    }
}
