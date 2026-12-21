<?php

namespace App\Tests\Functional;

use App\Enum\Status;
use App\Factory\TicketFactory;
use App\Factory\UserFactory;
use App\Service\DashboardStats;

final class DashboardTest extends AppTestCase
{
    public function testDashboardIsForbiddenToEmployees(): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $this->client->request('GET', '/dashboard');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/tickets');
        self::assertSelectorNotExists('a[href="/dashboard"]');
    }

    public function testHomeSendsEachRoleToItsPage(): void
    {
        foreach ([[UserFactory::createOne(), '/tickets'], [UserFactory::new()->technician()->create(), '/dashboard'], [UserFactory::new()->admin()->create(), '/dashboard']] as [$user, $page]) {
            $this->client->loginUser($user);
            $this->client->request('GET', '/');
            self::assertResponseRedirects($page);
            $this->client->followRedirect();
            self::assertResponseIsSuccessful();
        }
    }

    public function testFigures(): void
    {
        $karim = UserFactory::new()->technician()->create();
        $ago = static fn (string $time) => new \DateTimeImmutable('-'.$time);
        // Urgent (4 h) and created 5 hours ago: late
        TicketFactory::createOne(['impact' => 3, 'urgency' => 3, 'createdAt' => $ago('5 hours'), 'assignedTo' => $karim]);
        TicketFactory::createOne(['assignedTo' => $karim, 'status' => Status::EN_COURS, 'createdAt' => $ago('1 hour'), 'firstResponseAt' => $ago('30 minutes')]);
        TicketFactory::createOne(['status' => Status::RESOLU, 'createdAt' => $ago('2 hours'), 'resolvedAt' => new \DateTimeImmutable()]);
        // Solved long ago: out of the averages
        TicketFactory::createOne(['status' => Status::FERME, 'createdAt' => $ago('90 days'), 'resolvedAt' => $ago('60 days')]);

        $stats = self::getContainer()->get(DashboardStats::class);
        $figures = $stats->figures();

        self::assertSame([2, 1, 1, 1], [$figures['open'], $figures['urgent'], $figures['overdue'], $figures['resolvedToday']]);
        self::assertEqualsWithDelta(120, $figures['resolutionMinutes'], 1);
        self::assertEqualsWithDelta(30, $figures['responseMinutes'], 1);
        self::assertSame([1, 0], [$figures['slaMet'], $figures['slaLate']]);
        self::assertSame(['NOUVEAU' => 1, 'EN_COURS' => 1, 'EN_ATTENTE' => 0, 'RESOLU' => 1, 'FERME' => 1], $stats->byStatus());
        self::assertSame([1 => 1, 2 => 0, 3 => 0, 4 => 1], $stats->byPriority());
        self::assertSame(5, $stats->workload()[0]['workload']);
        $activity = $stats->activity();
        self::assertCount(30, $activity['created']);
        self::assertSame([3, 1], [array_sum($activity['created']), array_sum($activity['resolved'])]);
    }

    public function testTheNumberOfQueriesDoesNotDependOnTheNumberOfTickets(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $technician = UserFactory::new()->technician()->create();
        TicketFactory::createMany(3, ['assignedTo' => $technician]);
        $this->countQueries(); // from the second request on, Symfony also reloads the logged-in user
        $first = $this->countQueries();
        TicketFactory::createMany(15, ['assignedTo' => $technician]);

        self::assertSame($first, $this->countQueries());
        self::assertLessThan(20, $first);
    }

    private function countQueries(): int
    {
        $this->client->enableProfiler();
        $this->client->request('GET', '/dashboard');
        self::assertResponseIsSuccessful();

        // Only the reads: the profile also contains the INSERTs of the factories just above
        $queries = array_merge(...array_values($this->client->getProfile()->getCollector('db')->getQueries()));

        return \count(array_filter($queries, static fn (array $query) => str_starts_with($query['sql'], 'SELECT')));
    }
}
