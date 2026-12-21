<?php

namespace App\Tests\Functional;

use App\Entity\Department;
use App\Enum\Status;
use App\Factory\DepartmentFactory;
use App\Factory\TicketFactory;
use App\Factory\UserFactory;
use App\Service\BuildingMap;

final class BuildingTest extends AppTestCase
{
    public function testApiGivesTheOpenTicketsAndTheTechnicians(): void
    {
        $floor = DepartmentFactory::createOne(['name' => 'Comptabilité', 'floor' => 1, 'desks' => 10]);
        $karim = UserFactory::new()->technician()->create(['firstName' => 'Karim']);
        $ticket = TicketFactory::createOne(['department' => $floor, 'deskNumber' => 3, 'status' => Status::EN_COURS, 'assignedTo' => $karim]);
        TicketFactory::createOne(['department' => $floor, 'deskNumber' => 4, 'status' => Status::FERME]);

        $this->client->loginUser(UserFactory::new()->admin()->create());
        $data = $this->fetch();

        self::assertSame([$ticket->getId()], array_column($data['tickets'], 'id'));
        self::assertSame(3, $data['tickets'][0]['desk']);
        $department = array_values(array_filter($data['departments'], static fn (array $d) => 'Comptabilité' === $d['name']))[0];
        self::assertSame(1, $department['open']);
        self::assertCount(10, $department['desks']);
        self::assertSame(['Karim', $ticket->getId()], [$data['technicians'][0]['name'], $data['technicians'][0]['ticketId']]);
    }

    public function testAnEmployeeOnlySeesTheirOwnTickets(): void
    {
        $employee = UserFactory::createOne();
        $mine = TicketFactory::createOne(['createdBy' => $employee]);
        TicketFactory::createMany(3);
        $this->client->loginUser($employee);

        $data = $this->fetch();
        self::assertSame([$mine->getId()], array_column($data['tickets'], 'id'));
        self::assertSame(1, array_sum(array_column($data['departments'], 'open')));

        // The 2D plan uses the same data
        $crawler = $this->client->request('GET', '/building/plan');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.plan-ticket'));
    }

    public function testEveryDeskHasItsOwnPlaceInsideTheFloor(): void
    {
        $map = self::getContainer()->get(BuildingMap::class);
        foreach ([1, 4, 7, 12, 18, 24] as $desks) {
            $department = (new Department())->setName('Test')->setFloor(1)->setDesks($desks);
            $places = array_map(static fn (int $desk) => $map->deskPosition($department, $desk), range(1, $desks));
            self::assertCount($desks, array_unique(array_map('serialize', $places)));
            foreach ($places as $place) {
                self::assertLessThan(BuildingMap::WIDTH / 2 - 0.8, abs($place['x']));
                self::assertLessThan(BuildingMap::DEPTH / 2 - 0.4, abs($place['z']));
            }
        }
    }

    /** @return array<string, mixed> */
    private function fetch(): array
    {
        $this->client->request('GET', '/api/building');
        self::assertResponseIsSuccessful();

        return json_decode($this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
