<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\ListQuery;
use App\Repository\AuditLogRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Historia zmian w panelu (WF-39): kto, kiedy i co zmienił.
 */
#[Route('/{_locale}/admin/history', requirements: ['_locale' => 'pl|en'])]
#[IsGranted('ROLE_ADMIN')]
final class AuditLogController extends AbstractController
{
    private const TYPES = ['user', 'forecast', 'city', 'station', 'warning'];

    #[Route('', name: 'admin_history', methods: ['GET'])]
    public function index(Request $request, AuditLogRepository $log): Response
    {
        $list = ListQuery::fromRequest($request, AuditLogRepository::SORTABLE, 'desc', [
            'type' => self::TYPES,
        ]);

        return $this->render('admin/history/index.html.twig', [
            'list' => $list,
            'page' => $log->findPage($list),
            'types' => self::TYPES,
        ]);
    }
}
