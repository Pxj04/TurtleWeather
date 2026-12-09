<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\CityRepository;
use App\Service\FavoriteWeatherService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    /**
     * Strona główna = mapa pogody na pełnym ekranie, od razu pod "/" (bez przekierowania).
     * "/en" daje wersję angielską (przełącznik języka wróci w UI później — SRS 7).
     * ?city=ID od razu otwiera okienko z pogodą miejscowości (link do udostępnienia, działa też bez JS).
     */
    #[Route('/', name: 'app_root')]
    #[Route('/{_locale}', name: 'app_home', requirements: ['_locale' => 'pl|en'])]
    public function index(Request $request, CityRepository $cities, FavoriteWeatherService $favoriteWeather): Response
    {
        $city = $request->query->has('city') ? $cities->find($request->query->getInt('city')) : null;
        $user = $this->getUser();

        return $this->render('map/index.html.twig', [
            'city' => $city,
            'favorites' => $user instanceof User ? $favoriteWeather->summariesFor($user, $request->getLocale()) : [],
            'maxFavorites' => FavoriteWeatherService::MAX_FAVORITES,
        ]);
    }
}
