<?php

namespace App\Controller\Admin;

use App\Entity\Department;
use App\Entity\User;
use App\Exception\AdminActionRefused;
use App\Form\Admin\DepartmentType;
use App\Repository\DepartmentRepository;
use App\Service\AdminManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/departments')]
#[IsGranted(User::ROLE_ADMIN)]
final class DepartmentController extends AbstractController
{
    #[Route('', name: 'app_admin_departments', methods: ['GET'])]
    public function index(DepartmentRepository $departments): Response
    {
        return $this->render('admin/departments.html.twig', ['departments' => $departments->findBy([], ['floor' => 'DESC'])]);
    }

    /** Creation and edition share the same form. */
    #[Route('/new', name: 'app_admin_department_new', methods: ['GET', 'POST'])]
    #[Route('/{id<\d+>}/edit', name: 'app_admin_department_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, AdminManager $admin, ?Department $department = null): Response
    {
        $department ??= new Department();
        $form = $this->createForm(DepartmentType::class, $department)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $admin->save($department);
            $this->addFlash('success', \sprintf('Le service « %s » est enregistré.', $department));

            return $this->redirectToRoute('app_admin_departments', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/form.html.twig', [
            'form' => $form,
            'title' => $department->getId() ? 'Modifier '.$department : 'Nouveau service',
            'list_route' => 'app_admin_departments',
            'delete_url' => $department->getId() ? $this->generateUrl('app_admin_department_delete', ['id' => $department->getId()]) : null,
        ]);
    }

    #[Route('/{id<\d+>}/delete', name: 'app_admin_department_delete', methods: ['POST'])]
    #[IsCsrfTokenValid('admin-delete')]
    public function delete(Department $department, AdminManager $admin): Response
    {
        try {
            $admin->delete($department);
            $this->addFlash('success', 'Le service est supprimé.');
        } catch (AdminActionRefused $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_admin_departments', status: Response::HTTP_SEE_OTHER);
    }
}
