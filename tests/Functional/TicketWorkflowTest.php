<?php

namespace App\Tests\Functional;

use App\Enum\Priority;
use App\Enum\Status;
use App\Factory\TicketFactory;
use App\Factory\UserFactory;

final class TicketWorkflowTest extends AppTestCase
{
    public function testTechnicianCannotStartAnUnassignedTicket(): void
    {
        $ticket = TicketFactory::createOne();
        $this->client->loginUser(UserFactory::new()->technician()->create());

        $answer = $this->postJson('/tickets/'.$ticket->getId().'/transition/start', ['_token' => $this->token($ticket)]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('Ce ticket doit d\'abord être assigné à un technicien.', $answer['message']);
        self::assertSame(Status::NOUVEAU, $this->reload($ticket)->getStatus());
    }

    public function testResolveNeedsAComment(): void
    {
        $technician = UserFactory::new()->technician()->create();
        $ticket = TicketFactory::createOne(['assignedTo' => $technician, 'status' => Status::NOUVEAU]);
        $this->client->loginUser($technician);
        $url = '/tickets/'.$ticket->getId().'/transition/';
        $token = $this->token($ticket);

        $this->postJson($url.'start', ['_token' => $token]);
        self::assertResponseIsSuccessful();

        $answer = $this->postJson($url.'resolve', ['_token' => $token]);
        self::assertResponseStatusCodeSame(422);
        self::assertTrue($answer['commentRequired']);
        self::assertSame(Status::EN_COURS, $this->reload($ticket)->getStatus());

        $this->postJson($url.'resolve', ['_token' => $token, 'comment' => 'Câble remplacé.']);
        self::assertResponseIsSuccessful();
        $ticket = $this->reload($ticket);
        self::assertSame(Status::RESOLU, $ticket->getStatus());
        self::assertNotNull($ticket->getFirstResponseAt());
        self::assertNotNull($ticket->getResolvedAt());
        self::assertSame('Câble remplacé.', $ticket->getComments()->last()->getContent());
        self::assertSame(
            ['STATUS_CHANGED: Nouveau > En cours', 'STATUS_CHANGED: En cours > Résolu'],
            $this->history($ticket),
        );
    }

    public function testOnlyTheCreatorOrTheManagerConfirmsTheResolution(): void
    {
        $employee = UserFactory::createOne();
        $technician = UserFactory::new()->technician()->create();
        $ticket = TicketFactory::createOne(['createdBy' => $employee, 'assignedTo' => $technician, 'status' => Status::NOUVEAU]);

        $this->client->loginUser($technician);
        $token = $this->token($ticket);
        $url = '/tickets/'.$ticket->getId().'/transition/';
        $this->postJson($url.'start', ['_token' => $token]);
        $this->postJson($url.'resolve', ['_token' => $token, 'comment' => 'Fait.']);
        $answer = $this->postJson($url.'close', ['_token' => $token]);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('Seuls la personne qui a créé le ticket', $answer['message']);

        // Plain form, without JavaScript
        $this->client->loginUser($employee);
        $this->client->request('GET', '/tickets/'.$ticket->getId());
        $this->client->submitForm('Confirmer et fermer');
        self::assertResponseRedirects('/tickets/'.$ticket->getId());
        self::assertSame(Status::FERME, $this->reload($ticket)->getStatus());
    }

    public function testImpossibleJumpIsRefusedWithAReason(): void
    {
        $technician = UserFactory::new()->technician()->create();
        $ticket = TicketFactory::createOne(['assignedTo' => $technician]);
        $this->client->loginUser($technician);

        $answer = $this->postJson('/tickets/'.$ticket->getId().'/transition/resolve', ['_token' => $this->token($ticket), 'comment' => 'x']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('« Résoudre » est impossible : le ticket est au statut « Nouveau ».', $answer['message']);
    }

    public function testOnlyTheManagerAssigns(): void
    {
        $technician = UserFactory::new()->technician()->create(['firstName' => 'Karim', 'lastName' => 'Benali']);
        $ticket = TicketFactory::createOne();

        $this->client->loginUser($technician);
        $this->postJson('/tickets/'.$ticket->getId().'/assign', ['_token' => $this->token($ticket), 'technician' => $technician->getId()]);
        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->reload($ticket)->getAssignedTo());

        $this->client->loginUser(UserFactory::new()->admin()->create());
        $this->client->request('GET', '/tickets/'.$ticket->getId());
        $this->client->submitForm('Assigner', ['technician' => $technician->getId()]);
        self::assertSame('Karim Benali', $this->reload($ticket)->getAssignedTo()->getFullName());
        self::assertSame(['ASSIGNED:  > Karim Benali'], $this->history($ticket));
    }

    public function testAnEmployeeCannotBecomeTheTechnicianOfATicket(): void
    {
        $ticket = TicketFactory::createOne();
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $answer = $this->postJson('/tickets/'.$ticket->getId().'/assign', ['_token' => $this->token($ticket), 'technician' => $ticket->getCreatedBy()->getId()]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('Un ticket ne peut être assigné qu\'à un technicien actif.', $answer['message']);
    }

    public function testTechnicianTakesATicket(): void
    {
        $technician = UserFactory::new()->technician()->create();
        $ticket = TicketFactory::createOne();
        $this->client->loginUser($technician);

        $this->client->request('GET', '/tickets/'.$ticket->getId());
        $this->client->submitForm('Prendre en charge');

        self::assertSame($technician->getId(), $this->reload($ticket)->getAssignedTo()->getId());
    }

    public function testManagerOverridesThePriorityAndItIsLogged(): void
    {
        $ticket = TicketFactory::createOne(['impact' => 1, 'urgency' => 1]);
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/tickets/'.$ticket->getId());
        $this->client->submitForm('Appliquer', ['priority' => Priority::URGENTE->value]);

        $ticket = $this->reload($ticket);
        self::assertSame(Priority::URGENTE, $ticket->getPriority());
        self::assertTrue($ticket->isPriorityOverridden());
        self::assertSame(4 * 3600, $ticket->getDueAt()->getTimestamp() - $ticket->getCreatedAt()->getTimestamp());
        self::assertSame(['PRIORITY_CHANGED: Basse > Urgente (choix du responsable)'], $this->history($ticket));
    }

    public function testActionsWithoutCsrfTokenAreRefused(): void
    {
        $technician = UserFactory::new()->technician()->create();
        $ticket = TicketFactory::createOne(['assignedTo' => $technician]);
        $this->client->loginUser($technician);

        $this->postJson('/tickets/'.$ticket->getId().'/transition/start', []);

        self::assertFalse($this->client->getResponse()->isSuccessful());
        self::assertSame(Status::NOUVEAU, $this->reload($ticket)->getStatus());
    }
}
