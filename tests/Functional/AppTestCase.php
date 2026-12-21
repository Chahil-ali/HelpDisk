<?php

namespace App\Tests\Functional;

use App\Entity\Ticket;
use App\Entity\TicketHistory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Each test starts with an empty SQLite database and builds its own data with Foundry. */
abstract class AppTestCase extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** Reads the ticket again from the database, with the changes made by the last request. */
    protected function reload(Ticket $ticket): Ticket
    {
        $this->em()->clear();

        return $this->em()->find(Ticket::class, $ticket->getId());
    }

    /** CSRF token taken from a real form of the ticket page. */
    protected function token(Ticket $ticket): string
    {
        $crawler = $this->client->request('GET', '/tickets/'.$ticket->getId());
        self::assertResponseIsSuccessful();

        return $crawler->filter('input[name="_token"]')->first()->attr('value');
    }

    /**
     * Posts like the metro board does: JSON answer.
     *
     * @param array<string, scalar> $data
     *
     * @return array<string, mixed>
     */
    protected function postJson(string $url, array $data): array
    {
        $this->client->request('POST', $url, $data, server: ['HTTP_ACCEPT' => 'application/json']);

        return json_decode($this->client->getResponse()->getContent(), true) ?? [];
    }

    /** @return list<string> the history as "ACTION: old > new", oldest first */
    protected function history(Ticket $ticket): array
    {
        $lines = [];
        foreach ($this->em()->getRepository(TicketHistory::class)->findBy(['ticket' => $ticket->getId()], ['id' => 'ASC']) as $entry) {
            $lines[] = \sprintf('%s: %s > %s', $entry->getAction()->value, $entry->getOldValue(), $entry->getNewValue());
        }

        return $lines;
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
