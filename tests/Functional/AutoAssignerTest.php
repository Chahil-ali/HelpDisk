<?php

namespace App\Tests\Functional;

use App\Enum\Status;
use App\Exception\TicketActionRefused;
use App\Factory\CategoryFactory;
use App\Factory\TicketFactory;
use App\Factory\UserFactory;
use App\Service\AutoAssigner;

final class AutoAssignerTest extends AppTestCase
{
    public function testLeastLoadedTechnicianWins(): void
    {
        $busy = UserFactory::new()->technician()->create();
        $free = UserFactory::new()->technician()->create();
        TicketFactory::createOne(['assignedTo' => $busy, 'impact' => 3, 'urgency' => 3]); // weight 4
        TicketFactory::createOne(['assignedTo' => $free]); // weight 1
        // Closed work does not count
        TicketFactory::createMany(3, ['assignedTo' => $free, 'impact' => 3, 'urgency' => 3, 'status' => Status::FERME]);

        $result = $this->assigner()->assign(TicketFactory::createOne(), null);

        self::assertSame($free->getId(), $result->chosen->technician->getId());
        self::assertSame(1, $result->chosen->workload);
    }

    public function testMatchingSpecialtyIsPreferred(): void
    {
        $network = CategoryFactory::createOne();
        UserFactory::new()->technician()->create();
        $specialist = UserFactory::new()->technician()->create(['specialties' => [$network]]);
        TicketFactory::createOne(['assignedTo' => $specialist, 'impact' => 2, 'urgency' => 2]); // weight 2 < bonus 3

        $ticket = TicketFactory::createOne(['category' => $network]);
        $result = $this->assigner()->assign($ticket, null);

        self::assertSame($specialist->getId(), $result->chosen->technician->getId());
        self::assertSame(
            [\sprintf('ASSIGNED:  > Assigné automatiquement à %s (charge : 2, spécialité : oui)', $specialist->getFullName())],
            $this->history($ticket),
        );
    }

    public function testAnOverloadedSpecialistDoesNotGetEverything(): void
    {
        $network = CategoryFactory::createOne();
        $generalist = UserFactory::new()->technician()->create();
        $specialist = UserFactory::new()->technician()->create(['specialties' => [$network]]);
        TicketFactory::createOne(['assignedTo' => $specialist, 'impact' => 3, 'urgency' => 3]); // weight 4 > bonus 3

        $result = $this->assigner()->assign(TicketFactory::createOne(['category' => $network]), null);

        self::assertSame($generalist->getId(), $result->chosen->technician->getId());
    }

    public function testRoundRobinOnATie(): void
    {
        UserFactory::new()->technician()->create(['lastAssignedAt' => new \DateTimeImmutable('-1 hour')]);
        $waitingLonger = UserFactory::new()->technician()->create(['lastAssignedAt' => new \DateTimeImmutable('-2 days')]);

        $result = $this->assigner()->assign(TicketFactory::createOne(), null);

        self::assertSame($waitingLonger->getId(), $result->chosen->technician->getId());
    }

    public function testAbsentTechnicianIsNeverChosen(): void
    {
        $category = CategoryFactory::createOne();
        UserFactory::new()->technician()->create(['isAvailable' => false, 'specialties' => [$category]]);
        $present = UserFactory::new()->technician()->create();
        TicketFactory::createOne(['assignedTo' => $present, 'impact' => 3, 'urgency' => 3]);

        $result = $this->assigner()->assign(TicketFactory::createOne(['category' => $category]), null);
        self::assertSame($present->getId(), $result->chosen->technician->getId());
        self::assertCount(2, $result->candidates); // the absent one is compared, but greyed out

        $present->setIsAvailable(false);
        $this->em()->flush();
        $this->expectException(TicketActionRefused::class);
        $this->assigner()->assign(TicketFactory::createOne(), null);
    }

    public function testManagerAssignsEveryNewTicket(): void
    {
        $admin = UserFactory::new()->admin()->create();
        UserFactory::new()->technician()->many(2)->create();
        $tickets = TicketFactory::createMany(4);
        $this->client->loginUser($admin);

        $answer = $this->postJson('/tickets/auto-assign', ['_token' => $this->token($tickets[0])]);

        self::assertSame('4 tickets assignés automatiquement.', $answer['message']);
        // Same weight for all: two tickets each
        self::assertSame([2, 2], array_values(array_count_values(array_column($answer['assignments'], 'chosenId'))));
    }

    private function assigner(): AutoAssigner
    {
        return static::getContainer()->get(AutoAssigner::class);
    }
}
