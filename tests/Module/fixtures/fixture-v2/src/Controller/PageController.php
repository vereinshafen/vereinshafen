<?php

namespace Vereinshafen\Fixture\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PageController extends AbstractController
{
    #[Route('/fixture', name: 'fixture_page')]
    public function show(Connection $connection): Response
    {
        $tags = $connection->createQueryBuilder()
            ->select('COUNT(*)')
            ->from('fixture_tag')
            ->fetchOne();

        return $this->render('@FixtureModule/page.html.twig', ['tags' => $tags]);
    }
}
