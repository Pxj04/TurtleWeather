<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\CityRepository;
use App\Service\FavoriteWeatherService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/{_locale}/favorites', requirements: ['_locale' => 'pl|en'])]
#[IsGranted('ROLE_USER')]
final class FavoriteController extends AbstractController
{
    #[Route('/{id<\d+>}/toggle', name: 'app_favorite_toggle', methods: ['POST'])]
    public function toggle(
        int $id,
        Request $request,
        CityRepository $cities,
        EntityManagerInterface $em,
        FavoriteWeatherService $favoriteWeather,
    ): Response {
        $city = $cities->find($id) ?? throw new NotFoundHttpException();

        /** @var User $user */
        $user = $this->getUser();
        $flashError = null;

        if (!$this->isCsrfTokenValid('favorite-' . $city->getId(), (string) $request->request->get('_token'))) {
            $flashError = 'account.error.csrf';
        } elseif ($user->getFavoriteCities()->contains($city)) {
            $user->removeFavoriteCity($city);
            $em->flush();
        } elseif ($user->getFavoriteCities()->count() >= FavoriteWeatherService::MAX_FAVORITES) {
            $flashError = 'favorites.error.limit';
        } else {
            $user->addFavoriteCity($city);
            $em->flush();
        }

        $isFavorite = $user->getFavoriteCities()->contains($city);

        if (str_contains((string) $request->headers->get('Accept'), 'text/vnd.turbo-stream.html')) {
            return new Response(
                $this->renderView('favorites/toggle.stream.html.twig', [
                    'city' => $city,
                    'isFavorite' => $isFavorite,
                    'favorites' => $favoriteWeather->summariesFor($user, $request->getLocale()),
                    'maxFavorites' => FavoriteWeatherService::MAX_FAVORITES,
                    'flashError' => $flashError,
                ]),
                Response::HTTP_OK,
                ['Content-Type' => 'text/vnd.turbo-stream.html; charset=UTF-8'],
            );
        }

        if ($flashError !== null) {
            $this->addFlash('error', $flashError);
        }

        $params = $request->request->get('from') === 'panel' ? ['city' => $city->getId()] : [];

        return $this->redirectToRoute('app_home', $params, Response::HTTP_SEE_OTHER);
    }
}
