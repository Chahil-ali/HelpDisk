<?php

namespace App\Controller;

use App\Dto\TicketFilter;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\Status;
use App\Form\TicketFilterType;
use App\Security\TicketVoter;
use App\Service\MetroBoard;
use App\Service\TicketTransitioner;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** The metro board. The moves themselves are in TicketActionController. */
final class MetroController extends AbstractController
{
    #[Route('/metro', name: 'app_metro', methods: ['GET'])]
    public function index(Request $request, #[CurrentUser] User $user, MetroBoard $board, TicketTransitioner $transitioner): Response
    {
        $filter = new TicketFilter();
        $form = $this->createForm(TicketFilterType::class, $filter, ['board' => true])->handleRequest($request);
        $byTechnician = $this->isGranted(User::ROLE_TECH) && 'technicians' === $request->query->getString('view');

        return $this->render('metro/index.html.twig', [
            'form' => $form->createView(),
            'by_technician' => $byTechnician,
            'transitions' => $transitioner->map(),
            'labels' => array_combine(
                array_column(Status::cases(), 'value'),
                array_map(static fn (Status $s) => $s->label(), Status::cases()),
            ),
            'statuses' => Status::cases(),
        ] + ($byTechnician ? $board->lines($filter, $user) : $board->stations($filter, $user)));
    }

    /** Buttons of one carriage, loaded when its menu opens. */
    #[Route('/tickets/{id<\d+>}/menu', name: 'app_ticket_menu', methods: ['GET'])]
    #[IsGranted(TicketVoter::VIEW, subject: 'ticket')]
    public function menu(Ticket $ticket): Response
    {
        return $this->render('metro/_menu.html.twig', ['ticket' => $ticket]);
    }
}
