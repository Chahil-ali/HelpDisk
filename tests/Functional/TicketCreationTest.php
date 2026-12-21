<?php

namespace App\Tests\Functional;

use App\Entity\Ticket;
use App\Enum\Priority;
use App\Enum\Status;
use App\Factory\CategoryFactory;
use App\Factory\DepartmentFactory;
use App\Factory\TicketFactory;
use App\Factory\UserFactory;

final class TicketCreationTest extends AppTestCase
{
    public function testEmployeeCreatesATicketWithCalculatedPriorityAndDeadline(): void
    {
        $category = CategoryFactory::createOne();
        $department = DepartmentFactory::createOne(['desks' => 8]);
        $this->client->loginUser(UserFactory::createOne(['department' => $department]));

        $this->client->request('GET', '/tickets/new');
        $this->client->submitForm('Créer le ticket', [
            'ticket[title]' => 'Plus de réseau dans tout le service',
            'ticket[category]' => $category->getId(),
            'ticket[department]' => $department->getId(),
            'ticket[deskNumber]' => 4,
            'ticket[impact]' => 2,
            'ticket[urgency]' => 3,
            'ticket[description]' => 'Aucun poste ne voit le serveur depuis 9 h.',
        ]);

        $ticket = $this->em()->getRepository(Ticket::class)->findOneBy([]);
        self::assertResponseRedirects('/tickets/'.$ticket->getId());
        self::assertSame(\sprintf('HD-%s-0001', date('Y')), $ticket->getReference());
        self::assertSame(Status::NOUVEAU, $ticket->getStatus());
        // department × blocking = high priority, 24 hours
        self::assertSame(Priority::HAUTE, $ticket->getPriority());
        self::assertSame(24 * 3600, $ticket->getDueAt()->getTimestamp() - $ticket->getCreatedAt()->getTimestamp());
        self::assertSame(['CREATED:  > '], $this->history($ticket));
    }

    public function testInvalidTicketIsRefused(): void
    {
        $department = DepartmentFactory::createOne(['name' => 'Accueil', 'desks' => 3]);
        $this->client->loginUser(UserFactory::createOne(['department' => $department]));

        $this->client->request('GET', '/tickets/new');
        $this->client->submitForm('Créer le ticket', ['ticket[title]' => '', 'ticket[deskNumber]' => 12]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Donnez un titre au problème.');
        self::assertSelectorTextContains('form', 'Le service Accueil n\'a que 3 bureaux.');
        self::assertSame(0, $this->em()->getRepository(Ticket::class)->count());
    }

    public function testEmployeeCannotSeeTheTicketOfAnotherEmployee(): void
    {
        $ticket = TicketFactory::createOne();
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/tickets/'.$ticket->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testInternalNotesAreHiddenFromEmployees(): void
    {
        $employee = UserFactory::createOne();
        $technician = UserFactory::new()->technician()->create();
        $ticket = TicketFactory::createOne(['createdBy' => $employee, 'assignedTo' => $technician]);

        $this->client->loginUser($technician);
        $this->client->request('GET', '/tickets/'.$ticket->getId());
        $this->client->submitForm('Envoyer', ['comment[content]' => 'Poste à remplacer bientôt', 'comment[isInternal]' => '1']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.thread', 'Poste à remplacer bientôt');

        $this->client->loginUser($employee);
        $this->client->request('GET', '/tickets/'.$ticket->getId());
        self::assertSelectorTextNotContains('body', 'Poste à remplacer bientôt');
        self::assertSelectorTextNotContains('body', 'note interne');
    }
}
