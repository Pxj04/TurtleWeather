<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function index(Connection $connection): Response
    {
        $dbConnected = false;
        try {
            $connection->executeQuery('SELECT 1');
            $dbConnected = true;
        } catch (DbalException) {
            $dbConnected = false;
        }

        return $this->render('home/index.html.twig', [
            'dbConnected' => $dbConnected,
        ]);
    }
}
