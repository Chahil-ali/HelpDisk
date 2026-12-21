<?php

namespace App\Tests\Functional;

use App\Enum\Status;
use App\Factory\TicketFactory;
use App\Factory\UserFactory;

final class MetroTest extends AppTestCase
{
    public function testTicketsAreInTheRightStation(): void
    {
        $julie = UserFactory::new()->technician()->create();
        TicketFactory::createOne(['title' => 'Petit souci']);
        TicketFactory::createOne(['title' => 'Grosse panne', 'impact' => 3, 'urgency' => 3]);
        TicketFactory::createOne(['title' => 'En réparation', 'status' => Status::EN_COURS, 'assignedTo' => $julie]);
        TicketFactory::createMany(10, ['status' => Status::FERME, 'assignedTo' => $julie, 'closedAt' => new \DateTimeImmutable()]);

        $this->client->loginUser(UserFactory::new()->admin()->create());
        $crawler = $this->client->request('GET', '/metro');

        self::assertResponseIsSuccessful();
        $titles = static fn (string $status) => $crawler->filter("#platform-$status .carriage-title")->each(static fn ($node) => $node->text());
        self::assertSame(['Grosse panne', 'Petit souci'], $titles('NOUVEAU'), 'the most urgent carriage is first');
        self::assertSame(['En réparation'], $titles('EN_COURS'));
        self::assertCount(8, $titles('FERME'));
        self::assertSelectorTextContains('#platform-FERME .platform-more', 'Voir les 10 tickets fermés');
    }

    public function testOneLinePerTechnicianForTheManagerOnly(): void
    {
        [$karim] = UserFactory::new()->technician()->many(2)->create();
        TicketFactory::createOne(['assignedTo' => $karim, 'impact' => 3, 'urgency' => 3]);

        $this->client->loginUser(UserFactory::new()->admin()->create());
        $crawler = $this->client->request('GET', '/metro?view=technicians');
        self::assertCount(2, $crawler->filter('.tech-line'));
        self::assertSelectorTextContains("#line-{$karim->getId()} .load strong", '4');
        self::assertSelectorExists("#platform-{$karim->getId()}-NOUVEAU .carriage");

        $this->client->loginUser($karim);
        self::assertCount(1, $this->client->request('GET', '/metro?view=technicians')->filter('.tech-line'));

        // An employee keeps the simple line with their own tickets
        $this->client->loginUser(UserFactory::createOne());
        $crawler = $this->client->request('GET', '/metro?view=technicians');
        self::assertCount(0, $crawler->filter('.tech-line'));
        self::assertCount(0, $crawler->filter('.carriage'));
    }

    public function testMenuOffersOnlyTheAllowedActions(): void
    {
        $karim = UserFactory::new()->technician()->create();
        $ticket = TicketFactory::createOne(['status' => Status::EN_COURS, 'assignedTo' => $karim]);
        $url = "/tickets/{$ticket->getId()}/menu";

        $this->client->loginUser($karim);
        $this->client->request('GET', $url);
        self::assertSame(['Mettre en attente', 'Résoudre'], $this->client->getCrawler()->filter('button')->each(static fn ($node) => $node->text()));

        $this->client->loginUser(UserFactory::createOne());
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(403);
    }
}
