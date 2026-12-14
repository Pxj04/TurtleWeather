<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\ListQuery;
use App\Entity\User;
use App\Entity\WeatherWarning;
use App\Enum\Country;
use App\Form\WeatherWarningFormType;
use App\Repository\CityRepository;
use App\Repository\WeatherWarningRepository;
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
 * CRUD ostrzeżeń pogodowych w panelu administratora (WF-21).
 * Aktywne ostrzeżenie od razu widać w okienku miejscowości z danego regionu i na mapie (WF-22).
 */
#[Route('/{_locale}/admin/warnings', name: 'admin_warning', requirements: ['_locale' => 'pl|en', 'id' => '\d+'])]
#[IsGranted('ROLE_ADMIN')]
final class WarningController extends AbstractController
{
    private const LIST_PARAMS = ['q', 'sort', 'dir', 'page', 'country', 'level', 'state'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly WeatherWarningRepository $warnings,
        private readonly CityRepository $cities,
        private readonly AuditLogger $audit,
    ) {
    }

    #[Route('', name: '_list', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $list = ListQuery::fromRequest($request, array_keys(WeatherWarningRepository::SORTABLE), 'desc', [
            'country' => array_map(static fn (Country $c) => $c->value, Country::cases()),
            'level' => ['1', '2', '3'],
            'state' => ['active', 'upcoming', 'expired'],
        ]);

        return $this->render('admin/warnings/index.html.twig', [
            'list' => $list,
            'page' => $this->warnings->findAdminPage($list),
            'countries' => Country::cases(),
            'now' => new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
        ]);
    }

    #[Route('/new', name: '_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $warning = new WeatherWarning();
        $form = $this->createForm(WeatherWarningFormType::class, $warning, ['regions' => $this->cities->regionsByCountry(), 'locale' => $request->getLocale()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user = $this->getUser();
            $warning->setAuthor($user instanceof User ? $user : null);
            $this->em->persist($warning);
            $this->em->flush(); // najpierw zapis, żeby ostrzeżenie miało id do historii
            $this->audit->log('warning.create', 'warning', $warning->getId(), $this->label($warning));
            $this->em->flush();
            $this->addFlash('success', 'admin.warnings.flash.created');

            return $this->backToList($request);
        }

        return $this->renderForm($form, null);
    }

    #[Route('/{id}/edit', name: '_edit', methods: ['GET', 'POST'])]
    public function edit(WeatherWarning $warning, Request $request): Response
    {
        $form = $this->createForm(WeatherWarningFormType::class, $warning, ['regions' => $this->cities->regionsByCountry(), 'locale' => $request->getLocale()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->audit->log('warning.update', 'warning', $warning->getId(), $this->label($warning), $warning);
            $this->em->flush();
            $this->addFlash('success', 'admin.warnings.flash.updated');

            return $this->backToList($request);
        }

        return $this->renderForm($form, $warning);
    }

    #[Route('/{id}/delete', name: '_delete', methods: ['POST'])]
    public function delete(WeatherWarning $warning, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('admin-warning-'.$warning->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'admin.error.csrf');

            return $this->backToList($request);
        }

        $this->audit->log('warning.delete', 'warning', $warning->getId(), $this->label($warning));
        $this->em->remove($warning);
        $this->em->flush();
        $this->addFlash('success', 'admin.warnings.flash.deleted');

        return $this->backToList($request);
    }

    private function renderForm(FormInterface $form, ?WeatherWarning $warning): Response
    {
        return $this->render('admin/warnings/form.html.twig', [
            'form' => $form,
            'warning' => $warning,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function label(WeatherWarning $w): string
    {
        return \sprintf('%s (%d°, %s%s)', $w->getTitlePl(), $w->getLevel(), $w->getCountry()->value, $w->getRegion() ? ', '.$w->getRegion() : '');
    }

    private function backToList(Request $request): RedirectResponse
    {
        $params = array_intersect_key($request->query->all(), array_flip(self::LIST_PARAMS));

        return $this->redirectToRoute('admin_warning_list', $params, Response::HTTP_SEE_OTHER);
    }
}
