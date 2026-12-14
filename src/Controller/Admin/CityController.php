<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\ListQuery;
use App\Entity\City;
use App\Enum\Country;
use App\Form\CityFormType;
use App\Repository\CityRepository;
use App\Service\AuditLogger;
use App\Service\GeocodingService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * CRUD miejscowości w panelu administratora (WF-33).
 * Lista z wyszukiwaniem, filtrem i sortowaniem (WF-37), usuwanie z potwierdzeniem (WF-38),
 * każda zmiana w historii (WF-39). Współrzędne można pobrać z OWM Geocoding API.
 */
#[Route('/{_locale}/admin/cities', name: 'admin_city', requirements: ['_locale' => 'pl|en', 'id' => '\d+'])]
#[IsGranted('ROLE_ADMIN')]
final class CityController extends AbstractController
{
    private const LIST_PARAMS = ['q', 'sort', 'dir', 'page', 'country'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CityRepository $cities,
        private readonly AuditLogger $audit,
    ) {
    }

    #[Route('', name: '_list', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $list = ListQuery::fromRequest($request, array_keys(CityRepository::SORTABLE), 'asc', [
            'country' => array_map(static fn (Country $c) => $c->value, Country::cases()),
        ]);

        return $this->render('admin/cities/index.html.twig', [
            'list' => $list,
            'page' => $this->cities->findAdminPage($list),
            'countries' => Country::cases(),
        ]);
    }

    #[Route('/new', name: '_new', methods: ['GET', 'POST'])]
    public function new(Request $request, GeocodingService $geocoding): Response
    {
        $city = new City();
        $form = $this->createForm(CityFormType::class, $city);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($city);
            $this->em->flush(); // najpierw zapis, żeby miejscowość miała id do historii
            $this->audit->log('city.create', 'city', $city->getId(), $this->label($city));
            $this->em->flush();
            $this->addFlash('success', 'admin.cities.flash.created');

            return $this->backToList($request);
        }

        return $this->renderForm($form, null, $geocoding);
    }

    #[Route('/{id}/edit', name: '_edit', methods: ['GET', 'POST'])]
    public function edit(City $city, Request $request, GeocodingService $geocoding): Response
    {
        $form = $this->createForm(CityFormType::class, $city);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->audit->log('city.update', 'city', $city->getId(), $this->label($city), $city);
            $this->em->flush();
            $this->addFlash('success', 'admin.cities.flash.updated');

            return $this->backToList($request);
        }

        return $this->renderForm($form, $city, $geocoding);
    }

    #[Route('/{id}/delete', name: '_delete', methods: ['POST'])]
    public function delete(City $city, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('admin-city-'.$city->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'admin.error.csrf');

            return $this->backToList($request);
        }

        // Ulubione i alerty tej miejscowości usuwa baza (ON DELETE CASCADE).
        $this->audit->log('city.delete', 'city', $city->getId(), $this->label($city));
        $this->em->remove($city);
        $this->em->flush();
        $this->addFlash('success', 'admin.cities.flash.deleted');

        return $this->backToList($request);
    }

    /** Podpowiedź współrzędnych z OpenWeatherMap Geocoding API (WF-33). */
    #[Route('/geocode', name: '_geocode', methods: ['GET'])]
    public function geocode(Request $request, GeocodingService $geocoding): JsonResponse
    {
        $country = Country::tryFrom((string) $request->query->get('country')) ?? Country::PL;

        try {
            $results = $geocoding->search((string) $request->query->get('q'), $country, $request->getLocale());
        } catch (\RuntimeException) {
            return $this->json(['error' => true], Response::HTTP_BAD_GATEWAY);
        }

        return $this->json(['results' => $results]);
    }

    private function renderForm(FormInterface $form, ?City $city, GeocodingService $geocoding): Response
    {
        return $this->render('admin/cities/form.html.twig', [
            'form' => $form,
            'city' => $city,
            'regions' => $this->cities->regions(),
            'geocoding' => $geocoding->isAvailable(),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function label(City $c): string
    {
        return \sprintf('%s (%s, %s)', $c->getNamePl(), $c->getRegion(), $c->getCountry()->value);
    }

    private function backToList(Request $request): RedirectResponse
    {
        $params = array_intersect_key($request->query->all(), array_flip(self::LIST_PARAMS));

        return $this->redirectToRoute('admin_city_list', $params, Response::HTTP_SEE_OTHER);
    }
}
