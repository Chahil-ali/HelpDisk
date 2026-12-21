<?php

namespace App\Controller;

use App\Entity\Comment;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\Priority;
use App\Form\CommentType;
use App\Form\TicketType;
use App\Repository\UserRepository;
use App\Security\TicketVoter;
use App\Service\PriorityCalculator;
use App\Service\PriorityManager;
use App\Service\TicketCreator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Create, read and edit tickets. Status and assignment are in TicketActionController. */
#[Route('/tickets')]
final class TicketController extends AbstractController
{
    #[Route('/new', name: 'app_ticket_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user, TicketCreator $creator, PriorityCalculator $priorities): Response
    {
        $ticket = (new Ticket())->setDepartment($user->getDepartment());
        $form = $this->createForm(TicketType::class, $ticket)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $creator->create($ticket, $user);
            $this->addFlash('success', \sprintf('Ticket %s créé. Priorité : %s.', $ticket->getReference(), mb_strtolower($ticket->getPriority()->label())));

            return $this->redirectToRoute('app_ticket_show', ['id' => $ticket->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('ticket/new.html.twig', [
            'form' => $form,
            'matrix' => $priorities->matrix(),
            'priorities' => self::prioritiesForJs(),
        ]);
    }

    #[Route('/{id<\d+>}', name: 'app_ticket_show', methods: ['GET'])]
    #[IsGranted(TicketVoter::VIEW, subject: 'ticket')]
    public function show(Ticket $ticket, UserRepository $users, PriorityManager $priorities): Response
    {
        $commentForm = $this->createForm(CommentType::class, new Comment(), [
            'action' => $this->generateUrl('app_ticket_comment', ['id' => $ticket->getId()]),
            'allow_internal' => $this->isGranted(User::ROLE_TECH),
        ]);

        return $this->render('ticket/show.html.twig', [
            'ticket' => $ticket,
            'comment_form' => $commentForm,
            'technicians' => $this->isGranted(TicketVoter::ASSIGN, $ticket) ? $users->findTechnicians() : [],
            'calculated_priority' => $priorities->calculated($ticket),
        ]);
    }

    /** The boarding pass alone, loaded in the modal by the 3D building and the radar. */
    #[Route('/{id<\d+>}/card', name: 'app_ticket_card', methods: ['GET'])]
    #[IsGranted(TicketVoter::VIEW, subject: 'ticket')]
    public function card(Ticket $ticket): Response
    {
        return $this->render('ticket/card.html.twig', ['ticket' => $ticket]);
    }

    #[Route('/{id<\d+>}/edit', name: 'app_ticket_edit', methods: ['GET', 'POST'])]
    #[IsGranted(TicketVoter::EDIT, subject: 'ticket')]
    public function edit(Request $request, Ticket $ticket, #[CurrentUser] User $user, PriorityManager $priorityManager, PriorityCalculator $priorities): Response
    {
        $form = $this->createForm(TicketType::class, $ticket)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $priorityManager->refresh($ticket, $user);
            $this->addFlash('success', 'Ticket modifié.');

            return $this->redirectToRoute('app_ticket_show', ['id' => $ticket->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('ticket/edit.html.twig', [
            'ticket' => $ticket,
            'form' => $form,
            'matrix' => $priorities->matrix(),
            'priorities' => self::prioritiesForJs(),
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private static function prioritiesForJs(): array
    {
        $data = [];
        foreach (Priority::cases() as $priority) {
            $data[$priority->value] = ['label' => $priority->label(), 'hours' => $priority->slaHours(), 'sla' => $priority->slaLabel()];
        }

        return $data;
    }
}
