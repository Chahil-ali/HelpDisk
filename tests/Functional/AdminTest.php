<?php

namespace App\Tests\Functional;

use App\Entity\Category;
use App\Entity\Department;
use App\Entity\User;
use App\Enum\Status;
use App\Factory\CategoryFactory;
use App\Factory\DepartmentFactory;
use App\Factory\TicketFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminTest extends AppTestCase
{
    /** @return iterable<array{string}> */
    public static function pages(): iterable
    {
        yield ['/admin/users'];
        yield ['/admin/users/new'];
        yield ['/admin/departments'];
        yield ['/admin/departments/new'];
        yield ['/admin/categories'];
        yield ['/admin/categories/new'];
    }

    #[DataProvider('pages')]
    public function testOnlyTheManagerCanOpenTheAdministration(string $url): void
    {
        foreach ([[UserFactory::createOne(), 403], [UserFactory::new()->technician()->create(), 403], [UserFactory::new()->admin()->create(), 200]] as [$user, $status]) {
            $this->client->loginUser($user);
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame($status);
        }
    }

    public function testCreateATechnician(): void
    {
        $network = CategoryFactory::createOne(['name' => 'Réseau']);
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $crawler = $this->client->request('GET', '/admin/users/new');
        $form = $crawler->selectButton('Enregistrer')->form([
            'user[firstName]' => 'Inès',
            'user[lastName]' => 'Martin',
            'user[email]' => 'ines@helpdesk.test',
            'user[plainPassword]' => 'motdepasse',
            'user[mainRole]' => User::ROLE_TECH,
            'user[avatarColor]' => '#22d3ee',
        ]);
        $form['user[specialties]'][0]->tick();
        $this->client->submit($form);
        self::assertResponseRedirects('/admin/users');

        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => 'ines@helpdesk.test']);
        self::assertTrue($user->isTechnician());
        self::assertSame([$network->getId()], $user->getSpecialties()->map(static fn (Category $c) => $c->getId())->toArray());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'motdepasse'));
    }

    public function testFormErrorsAreShown(): void
    {
        UserFactory::createOne(['email' => 'deja@helpdesk.test']);
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $this->client->request('GET', '/admin/users/new');
        $this->client->submitForm('Enregistrer', ['user[firstName]' => 'A', 'user[lastName]' => 'B', 'user[email]' => 'deja@helpdesk.test', 'user[plainPassword]' => 'court']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.admin-form', 'Cette adresse est déjà utilisée.');
        self::assertSelectorTextContains('.admin-form', 'au moins 8 caractères');
    }

    public function testATechnicianWithOpenTicketsCannotBeDisabled(): void
    {
        $technician = UserFactory::new()->technician()->create();
        TicketFactory::createOne(['assignedTo' => $technician, 'status' => Status::EN_COURS]);
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $crawler = $this->client->request('GET', '/admin/users/'.$technician->getId().'/edit');
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['user[isActive]']->untick();
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.admin-form', 'a encore 1 ticket ouvert');
        $this->em()->clear();
        self::assertTrue($this->em()->find(User::class, $technician->getId())->isActive());
    }

    public function testTheManagerCannotRemoveTheirOwnRights(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/users/'.$admin->getId().'/edit');
        // Forged request: the browser would not send the two disabled fields
        $values = $crawler->selectButton('Enregistrer')->form()->getPhpValues();
        unset($values['user']['isActive']);
        $values['user']['mainRole'] = User::ROLE_USER;
        $this->client->request('POST', '/admin/users/'.$admin->getId().'/edit', $values);

        $this->em()->clear();
        $admin = $this->em()->find(User::class, $admin->getId());
        self::assertSame(User::ROLE_ADMIN, $admin->getMainRole());
        self::assertTrue($admin->isActive());
    }

    public function testADisabledAccountIsLoggedOutAtOnce(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);
        $this->client->request('GET', '/tickets');
        self::assertResponseIsSuccessful();

        $this->em()->find(User::class, $user->getId())->setIsActive(false);
        $this->em()->flush();
        $this->client->request('GET', '/tickets');
        self::assertResponseRedirects('/login');
    }

    public function testAMistakeOnOnesOwnAccountDoesNotLogOut(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $this->client->loginUser($admin);
        $url = '/admin/users/'.$admin->getId().'/edit';
        $this->client->request('GET', $url);
        $this->client->submitForm('Enregistrer', ['user[email]' => 'pas une adresse']);
        self::assertResponseStatusCodeSame(422);
        self::assertInputValueSame('user[email]', 'pas une adresse');
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        // Changing one's own password keeps the session open
        $this->client->submitForm('Enregistrer', ['user[plainPassword]' => 'nouveau-mot']);
        self::assertResponseRedirects('/admin/users');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testDepartmentsAndCategories(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create(['department' => null]));
        DepartmentFactory::createOne(['name' => 'Accueil', 'floor' => 0]);

        // Two departments cannot share a floor
        $this->client->request('GET', '/admin/departments/new');
        $this->client->submitForm('Enregistrer', ['department[name]' => 'Juridique', 'department[floor]' => 0, 'department[desks]' => 4]);
        self::assertResponseStatusCodeSame(422);
        $this->client->submitForm('Enregistrer', ['department[name]' => 'Juridique', 'department[floor]' => 9, 'department[desks]' => 4]);
        self::assertResponseRedirects('/admin/departments');

        $this->client->request('GET', '/admin/categories/new');
        $this->client->submitForm('Enregistrer', ['category[name]' => 'Téléphonie', 'category[icon]' => '📞']);
        self::assertResponseRedirects('/admin/categories');

        // Unused: can be deleted
        $category = $this->em()->getRepository(Category::class)->findOneBy(['name' => 'Téléphonie']);
        $this->client->request('GET', '/admin/categories/'.$category->getId().'/edit');
        $this->client->submitForm('Supprimer');
        self::assertNull($this->em()->getRepository(Category::class)->findOneBy(['name' => 'Téléphonie']));
    }

    public function testSomethingUsedByATicketCannotBeDeleted(): void
    {
        $ticket = TicketFactory::createOne();
        $this->client->loginUser(UserFactory::new()->admin()->create());
        foreach (['departments' => $ticket->getDepartment(), 'categories' => $ticket->getCategory(), 'users' => $ticket->getCreatedBy()] as $path => $entity) {
            $this->client->request('GET', '/admin/'.$path.'/'.$entity->getId().'/edit');
            $this->client->submitForm('Supprimer');
            $this->client->followRedirect();
            self::assertSelectorExists('.toast-error');
        }
        $this->em()->clear();
        self::assertNotNull($this->em()->find(Department::class, $ticket->getDepartment()->getId()));
        self::assertNotNull($this->em()->find(Category::class, $ticket->getCategory()->getId()));
        self::assertNotNull($this->em()->find(User::class, $ticket->getCreatedBy()->getId()));
    }

    public function testDeletionNeedsTheToken(): void
    {
        $category = CategoryFactory::createOne();
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $this->client->request('POST', '/admin/categories/'.$category->getId().'/delete', ['_token' => 'faux']);
        self::assertNotNull($this->em()->find(Category::class, $category->getId()));
    }

    public function testErrorPagesAreInFrench(): void
    {
        // In debug mode Symfony shows its own error page: /_error/ previews the production one
        $twig = self::getContainer()->get('twig');
        foreach ([404 => 'Cette station n’existe pas', 403 => 'Accès réservé'] as $code => $text) {
            $html = $twig->render("@Twig/Exception/error$code.html.twig", ['status_code' => $code, 'status_text' => '']);
            self::assertStringContainsString($text, $html);
        }
        self::assertStringContainsString('Trafic interrompu', $twig->render('@Twig/Exception/error.html.twig', ['status_code' => 500, 'status_text' => '']));
    }
}
