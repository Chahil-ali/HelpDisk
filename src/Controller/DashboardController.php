<?php

namespace App\Controller;

use App\Entity\Ticket;
use App\Entity\User;
use App\Service\DashboardCharts;
use App\Service\DashboardStats;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_TECH)]
final class DashboardController extends AbstractController
{
    #[Route('/dashboard', name: 'app_dashboard', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, DashboardStats $stats, DashboardCharts $charts): Response
    {
        $figures = $stats->figures();
        $byStatus = $stats->byStatus();
        $workload = $stats->workload();
        $activity = $stats->activity();

        // One query gives the radar and both lists
        $open = $stats->openTickets($user);
        $unassigned = array_filter($open, static fn (Ticket $t) => null === $t->getAssignedTo());
        usort($unassigned, static fn (Ticket $a, Ticket $b) => [$b->getPriority()->value, $a->getDueAt()] <=> [$a->getPriority()->value, $b->getDueAt()]);

        return $this->render('dashboard/index.html.twig', [
            'figures' => $figures,
            'by_status' => $byStatus,
            'workload' => $workload,
            'activity' => $activity,
            'open_tickets' => $open,
            'oldest' => \array_slice($open, 0, 5),
            'unassigned' => \array_slice($unassigned, 0, 5),
            'charts' => [
                'status' => $charts->status($byStatus),
                'priority' => $charts->priority($stats->byPriority()),
                'category' => $charts->category($stats->byCategory()),
                'workload' => $charts->workload($workload),
                'activity' => $charts->activity($activity),
                'sla' => $charts->sla($figures['slaMet'], $figures['slaLate']),
            ],
        ]);
    }
}
