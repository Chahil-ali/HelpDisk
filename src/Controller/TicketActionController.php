<?php

namespace App\Controller;

use App\Dto\AutoAssignment;
use App\Entity\Comment;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\Priority;
use App\Exception\CommentRequired;
use App\Exception\TicketActionRefused;
use App\Form\CommentType;
use App\Repository\UserRepository;
use App\Security\TicketVoter;
use App\Service\AutoAssigner;
use App\Service\PriorityManager;
use App\Service\TicketAssigner;
use App\Service\TicketCommenter;
use App\Service\TicketTransitioner;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Every action that changes an existing ticket.
 * Each route answers in two ways: JSON for the metro board (Accept: application/json),
 * redirect + message for a normal form. So everything also works without JavaScript.
 */
#[Route('/tickets')]
final class TicketActionController extends AbstractController
{
    private const CSRF = 'ticket-action';

    /** The small form asking for a comment, loaded in the modal. */
    #[Route('/{id<\d+>}/transition/{transition}', name: 'app_ticket_transition_form', methods: ['GET'])]
    #[IsGranted(TicketVoter::VIEW, subject: 'ticket')]
    public function transitionForm(Ticket $ticket, string $transition, TicketTransitioner $transitioner): Response
    {
        try {
            $transitioner->check($ticket, $transition);
        } catch (TicketActionRefused $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_ticket_show', ['id' => $ticket->getId()]);
        }

        return $this->render('ticket/transition_form.html.twig', [
            'ticket' => $ticket,
            'transition' => $transition,
            'label' => $transitioner->label($transition),
            'comment_label' => $transitioner->metadata($transition, 'comment_label') ?? 'Commentaire (facultatif)',
            'comment_help' => $transitioner->metadata($transition, 'comment_help'),
            'required' => (bool) $transitioner->metadata($transition, 'requires_comment'),
        ]);
    }

    #[Route('/{id<\d+>}/transition/{transition}', name: 'app_ticket_transition', methods: ['POST'])]
    #[IsCsrfTokenValid(self::CSRF)]
    #[IsGranted(TicketVoter::VIEW, subject: 'ticket')]
    public function transition(Request $request, Ticket $ticket, string $transition, #[CurrentUser] User $user, TicketTransitioner $transitioner): Response
    {
        try {
            $transitioner->apply($ticket, $transition, $user, $request->request->getString('comment'));
        } catch (CommentRequired $e) {
            // Not an error: the browser must now ask for the comment
            if (self::wantsJson($request)) {
                return $this->json([
                    'ok' => false,
                    'commentRequired' => true,
                    'message' => $e->getMessage(),
                    'formUrl' => $this->generateUrl('app_ticket_transition_form', ['id' => $ticket->getId(), 'transition' => $transition]),
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            return $this->redirectToRoute('app_ticket_transition_form', ['id' => $ticket->getId(), 'transition' => $transition], Response::HTTP_SEE_OTHER);
        } catch (TicketActionRefused $e) {
            return $this->refuse($request, $ticket, $e);
        }

        if ('resolve' === $transition && !self::wantsJson($request)) {
            $this->addFlash('tear', $ticket->getId()); // plays the stub tear-off once on the ticket page
        }

        return $this->succeed($request, $ticket, \sprintf('%s est maintenant « %s ».', $ticket->getReference(), $ticket->getStatus()->label()));
    }

    #[Route('/{id<\d+>}/take', name: 'app_ticket_take', methods: ['POST'])]
    #[IsCsrfTokenValid(self::CSRF)]
    #[IsGranted(TicketVoter::TAKE, subject: 'ticket', message: 'Ce ticket ne peut pas être pris en charge.')]
    public function take(Request $request, Ticket $ticket, #[CurrentUser] User $user, TicketAssigner $assigner): Response
    {
        return $this->assignTo($request, $ticket, $user, $user, $assigner);
    }

    #[Route('/{id<\d+>}/assign', name: 'app_ticket_assign', methods: ['POST'])]
    #[IsCsrfTokenValid(self::CSRF)]
    #[IsGranted(TicketVoter::ASSIGN, subject: 'ticket')]
    public function assign(Request $request, Ticket $ticket, #[CurrentUser] User $user, TicketAssigner $assigner, UserRepository $users): Response
    {
        $technician = $users->find($request->request->getInt('technician'));
        if (null === $technician) {
            return $this->refuse($request, $ticket, new TicketActionRefused('Choisissez un technicien dans la liste.'));
        }

        return $this->assignTo($request, $ticket, $technician, $user, $assigner);
    }

    #[Route('/{id<\d+>}/auto-assign', name: 'app_ticket_auto_assign', methods: ['POST'])]
    #[IsCsrfTokenValid(self::CSRF)]
    #[IsGranted(TicketVoter::ASSIGN, subject: 'ticket')]
    public function autoAssign(Request $request, Ticket $ticket, #[CurrentUser] User $user, AutoAssigner $autoAssigner): Response
    {
        try {
            $result = $autoAssigner->assign($ticket, $user);
        } catch (TicketActionRefused $e) {
            return $this->refuse($request, $ticket, $e);
        }

        return $this->succeed($request, $ticket, $result->message(), ['assignments' => [$result->toArray()]]);
    }

    #[Route('/auto-assign', name: 'app_ticket_auto_assign_all', methods: ['POST'])]
    #[IsCsrfTokenValid(self::CSRF)]
    #[IsGranted(User::ROLE_ADMIN)]
    public function autoAssignAll(Request $request, #[CurrentUser] User $user, AutoAssigner $autoAssigner): Response
    {
        try {
            $results = $autoAssigner->assignAll($user);
        } catch (TicketActionRefused $e) {
            return $this->refuse($request, null, $e);
        }
        $message = match (\count($results)) {
            0 => 'Aucun nouveau ticket à assigner.',
            1 => '1 ticket assigné automatiquement.',
            default => \sprintf('%d tickets assignés automatiquement.', \count($results)),
        };

        return $this->succeed($request, null, $message, ['assignments' => array_map(static fn (AutoAssignment $r) => $r->toArray(), $results)]);
    }

    #[Route('/{id<\d+>}/priority', name: 'app_ticket_priority', methods: ['POST'])]
    #[IsCsrfTokenValid(self::CSRF)]
    #[IsGranted(User::ROLE_ADMIN)]
    #[IsGranted(TicketVoter::EDIT, subject: 'ticket')]
    public function priority(Request $request, Ticket $ticket, #[CurrentUser] User $user, PriorityManager $priorities): Response
    {
        // An empty value means "go back to the calculated priority"
        $value = $request->request->getString('priority');
        $priority = Priority::tryFrom((int) $value);
        if ('' !== $value && null === $priority) {
            return $this->refuse($request, $ticket, new TicketActionRefused('Cette priorité n\'existe pas.'));
        }
        $priorities->override($ticket, $priority, $user);

        return $this->succeed($request, $ticket, \sprintf('Priorité de %s : %s.', $ticket->getReference(), mb_strtolower($ticket->getPriority()->label())));
    }

    #[Route('/{id<\d+>}/comment', name: 'app_ticket_comment', methods: ['POST'])]
    #[IsGranted(TicketVoter::COMMENT, subject: 'ticket')]
    public function comment(Request $request, Ticket $ticket, #[CurrentUser] User $user, TicketCommenter $commenter): Response
    {
        $comment = new Comment();
        $form = $this->createForm(CommentType::class, $comment, ['allow_internal' => $this->isGranted(User::ROLE_TECH)])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $commenter->add($ticket, $comment, $user);
            $this->addFlash('success', $comment->isInternal() ? 'Note interne ajoutée.' : 'Message envoyé.');
        } else {
            foreach ($form->getErrors(true) as $error) {
                $this->addFlash('error', $error->getMessage());
            }
        }

        return $this->redirectToRoute('app_ticket_show', ['id' => $ticket->getId(), '_fragment' => 'messages'], Response::HTTP_SEE_OTHER);
    }

    private function assignTo(Request $request, Ticket $ticket, User $technician, User $actor, TicketAssigner $assigner): Response
    {
        try {
            $assigner->assign($ticket, $technician, $actor);
        } catch (TicketActionRefused $e) {
            return $this->refuse($request, $ticket, $e);
        }

        return $this->succeed($request, $ticket, \sprintf('%s → assigné à %s', $ticket->getReference(), $technician->getFirstName()));
    }

    /** @param array<string, mixed> $extra */
    private function succeed(Request $request, ?Ticket $ticket, string $message, array $extra = []): Response
    {
        if (self::wantsJson($request)) {
            return $this->json(['ok' => true, 'message' => $message] + $extra);
        }
        $this->addFlash('success', $message);

        return $this->back($ticket);
    }

    private function refuse(Request $request, ?Ticket $ticket, TicketActionRefused $e): Response
    {
        if (self::wantsJson($request)) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()], Response::HTTP_CONFLICT);
        }
        $this->addFlash('error', $e->getMessage());

        return $this->back($ticket);
    }

    private function back(?Ticket $ticket): Response
    {
        return null === $ticket
            ? $this->redirectToRoute('app_home', status: Response::HTTP_SEE_OTHER)
            : $this->redirectToRoute('app_ticket_show', ['id' => $ticket->getId()], Response::HTTP_SEE_OTHER);
    }

    private static function wantsJson(Request $request): bool
    {
        return \in_array('application/json', $request->getAcceptableContentTypes(), true);
    }
}
