<?php

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    /** Sends each role to its most useful page. */
    #[Route('/', name: 'app_home')]
    public function index(): Response
    {
        return $this->redirectToRoute($this->isGranted(User::ROLE_TECH) ? 'app_dashboard' : 'app_ticket_index');
    }
}
