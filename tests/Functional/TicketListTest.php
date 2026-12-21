<?php

namespace App\Tests\Functional;

use App\Enum\Status;
use App\Factory\TicketFactory;
use App\Factory\UserFactory;

final class TicketListTest extends AppTestCase
{
    public function testEachRoleSeesItsOwnList(): void
    {
        $employee = UserFactory::createOne();
        [$karim, $julie] = UserFactory::new()->technician()->many(2)->create();
        TicketFactory::createOne(['title' => 'Ticket de l\'employé', 'createdBy' => $employee, 'assignedTo' => $julie]);
        TicketFactory::createOne(['title' => 'Ticket de Karim', 'assignedTo' => $karim]);
        TicketFactory::createOne(['title' => 'Ticket libre']);

        self::assertSame(['Ticket de l\'employé'], $this->titles($employee));
        self::assertEqualsCanonicalizing(['Ticket de Karim', 'Ticket libre'], $this->titles($karim));
        self::assertCount(3, $this->titles(UserFactory::new()->admin()->create()));
    }

    public function testFilters(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $technician = UserFactory::new()->technician()->create();
        TicketFactory::createOne(['title' => 'Urgent en retard', 'impact' => 3, 'urgency' => 3, 'createdAt' => new \DateTimeImmutable('-2 days')]);
        TicketFactory::createOne(['title' => 'Basse récente', 'assignedTo' => $technician]);
        TicketFactory::createOne(['title' => 'Ancienne fermée', 'status' => Status::FERME, 'createdAt' => new \DateTimeImmutable('-20 days')]);

        self::assertSame(['Urgent en retard'], $this->titles($admin, '?overdue=1'));
        self::assertSame(['Urgent en retard'], $this->titles($admin, '?priority=4'));
        self::assertSame(['Ancienne fermée'], $this->titles($admin, '?status=FERME'));
        self::assertSame(['Basse récente'], $this->titles($admin, '?technician='.$technician->getId()));
        self::assertEqualsCanonicalizing(['Urgent en retard', 'Ancienne fermée'], $this->titles($admin, '?technician=none'));
        self::assertSame(['Ancienne fermée'], $this->titles($admin, '?to='.date('Y-m-d', strtotime('-10 days'))));
        self::assertSame(['Basse récente'], $this->titles($admin, '?q=récente'));
        self::assertSame([], $this->titles($admin, '?q='.urlencode('%')));
        self::assertSame(['Urgent en retard', 'Ancienne fermée', 'Basse récente'], $this->titles($admin, '?sort=t.priority&direction=desc'), 'sorted by priority');
        // Nonsense in the URL never breaks the page
        self::assertCount(3, $this->titles($admin, '?sort=t.password&page=-4&status=XXX'));
    }

    public function testCsvExportFollowsTheFiltersAndIsSafe(): void
    {
        TicketFactory::createOne(['title' => '=HYPERLINK("http://example.test")', 'impact' => 3, 'urgency' => 3]);
        TicketFactory::createOne(['title' => 'Ticket ignoré']);
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $this->client->request('GET', '/tickets/export.csv?priority=4');
        $csv = $this->client->getInternalResponse()->getContent();

        self::assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');
        self::assertStringStartsWith("\u{FEFF}Référence;Titre;", $csv);
        self::assertStringContainsString('\'=HYPERLINK', $csv);
        self::assertStringNotContainsString('Ticket ignoré', $csv);
    }

    /** @return list<string> */
    private function titles(object $user, string $query = ''): array
    {
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/tickets'.$query);
        self::assertResponseIsSuccessful();

        return $crawler->filter('.cell-title a')->each(static fn ($node) => $node->text());
    }
}
