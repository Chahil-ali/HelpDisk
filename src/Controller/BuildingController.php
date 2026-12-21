<?php

namespace App\Controller;

use App\Entity\User;
use App\Service\BuildingMap;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class BuildingController extends AbstractController
{
    #[Route('/building', name: 'app_building', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('building/index.html.twig');
    }

    /** The 2D plan, in a Turbo Frame: fallback without WebGL and simple alternative for everybody. */
    #[Route('/building/plan', name: 'app_building_plan', methods: ['GET'])]
    public function plan(#[CurrentUser] User $user, BuildingMap $map): Response
    {
        return $this->render('building/plan.html.twig', ['map' => $map->data($user)]);
    }

    /** Data of the 3D scene. */
    #[Route('/api/building', name: 'app_api_building', methods: ['GET'])]
    public function data(#[CurrentUser] User $user, BuildingMap $map): JsonResponse
    {
        return $this->json($map->data($user));
    }
}
