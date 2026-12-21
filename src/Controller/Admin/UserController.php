<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Exception\AdminActionRefused;
use App\Form\Admin\UserType;
use App\Repository\TicketRepository;
use App\Repository\UserRepository;
use App\Service\AdminManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/users')]
#[IsGranted(User::ROLE_ADMIN)]
final class UserController extends AbstractController
{
    #[Route('', name: 'app_admin_users', methods: ['GET'])]
    public function index(UserRepository $users, TicketRepository $tickets): Response
    {
        return $this->render('admin/users.html.twig', ['users' => $users->findBy([], ['lastName' => 'ASC', 'firstName' => 'ASC']), 'workloads' => $tickets->workloadByTechnician()]);
    }

    /** Creation and edition share the same form. */
    #[Route('/new', name: 'app_admin_user_new', methods: ['GET', 'POST'])]
    #[Route('/{id<\d+>}/edit', name: 'app_admin_user_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, AdminManager $admin, #[CurrentUser] User $me, ?User $user = null): Response
    {
        $user ??= new User();
        $form = $this->createForm(UserType::class, $user, ['is_self' => $user === $me])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $admin->saveUser($user, $form->get('plainPassword')->getData());
                $this->addFlash('success', \sprintf('Le compte de %s est enregistré.', $user));

                return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
            } catch (AdminActionRefused $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }
        // The form still shows the typed values
        if ($form->isSubmitted()) {
            $admin->discard($user);
        }

        return $this->render('admin/user_form.html.twig', [
            'form' => $form,
            'title' => $user->getId() ? 'Modifier '.$user : 'Nouvel utilisateur',
            'list_route' => 'app_admin_users',
            'delete_url' => $user->getId() ? $this->generateUrl('app_admin_user_delete', ['id' => $user->getId()]) : null,
        ]);
    }

    #[Route('/{id<\d+>}/delete', name: 'app_admin_user_delete', methods: ['POST'])]
    #[IsCsrfTokenValid('admin-delete')]
    public function delete(User $user, AdminManager $admin, #[CurrentUser] User $me): Response
    {
        try {
            if ($user === $me) {
                throw new AdminActionRefused('Vous ne pouvez pas supprimer votre propre compte.');
            }
            $admin->delete($user);
            $this->addFlash('success', 'Le compte est supprimé.');
        } catch (AdminActionRefused $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
    }
}
