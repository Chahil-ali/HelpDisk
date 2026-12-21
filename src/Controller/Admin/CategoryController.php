<?php

namespace App\Controller\Admin;

use App\Entity\Category;
use App\Entity\User;
use App\Exception\AdminActionRefused;
use App\Form\Admin\CategoryType;
use App\Repository\CategoryRepository;
use App\Service\AdminManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/categories')]
#[IsGranted(User::ROLE_ADMIN)]
final class CategoryController extends AbstractController
{
    #[Route('', name: 'app_admin_categories', methods: ['GET'])]
    public function index(CategoryRepository $categories): Response
    {
        return $this->render('admin/categories.html.twig', ['categories' => $categories->findBy([], ['name' => 'ASC'])]);
    }

    /** Creation and edition share the same form. */
    #[Route('/new', name: 'app_admin_category_new', methods: ['GET', 'POST'])]
    #[Route('/{id<\d+>}/edit', name: 'app_admin_category_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, AdminManager $admin, ?Category $category = null): Response
    {
        $category ??= new Category();
        $form = $this->createForm(CategoryType::class, $category)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $admin->save($category);
            $this->addFlash('success', \sprintf('La catégorie « %s » est enregistrée.', $category));

            return $this->redirectToRoute('app_admin_categories', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/form.html.twig', [
            'form' => $form,
            'title' => $category->getId() ? 'Modifier '.$category : 'Nouvelle catégorie',
            'list_route' => 'app_admin_categories',
            'delete_url' => $category->getId() ? $this->generateUrl('app_admin_category_delete', ['id' => $category->getId()]) : null,
        ]);
    }

    #[Route('/{id<\d+>}/delete', name: 'app_admin_category_delete', methods: ['POST'])]
    #[IsCsrfTokenValid('admin-delete')]
    public function delete(Category $category, AdminManager $admin): Response
    {
        try {
            $admin->delete($category);
            $this->addFlash('success', 'La catégorie est supprimée.');
        } catch (AdminActionRefused $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_admin_categories', status: Response::HTTP_SEE_OTHER);
    }
}
