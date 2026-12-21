<?php

namespace App\Tests\Functional;

use App\Enum\Status;
use App\Factory\TicketFactory;
use App\Factory\UserFactory;
use App\Mercure\HubToken;
use App\Mercure\LiveUpdates;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mercure\Hub;
use Symfony\Component\Mercure\ProtocolVersion;

final class LiveUpdatesTest extends AppTestCase
{
    /** @var list<array{url: string, body: string, token: string}> */
    private array $sent = [];

    public function testOneMessageWithoutDataIsSentPerRequest(): void
    {
        UserFactory::new()->technician()->many(2)->create();
        $tickets = TicketFactory::createMany(3, ['status' => Status::NOUVEAU, 'assignedTo' => null]);
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $token = $this->token($tickets[0]);
        $this->useHub(new MockResponse('urn:uuid:1'));

        $this->postJson('/tickets/auto-assign', ['_token' => $token]);
        self::assertResponseIsSuccessful();

        self::assertCount(1, $this->sent, 'Three tickets assigned, one message');
        self::assertSame('http://hub.test/.well-known/mercure', $this->sent[0]['url']);
        self::assertSame('topic=helpdesk%2Ftickets&data=%7B%7D', $this->sent[0]['body']);

        // The token is signed with the shared key and only allows this topic
        [$header, $payload, $signature] = explode('.', $this->sent[0]['token']);
        self::assertSame(rtrim(strtr(base64_encode(hash_hmac('sha256', "$header.$payload", 'secret', true)), '+/', '-_'), '='), $signature);
        self::assertSame([LiveUpdates::TOPIC], json_decode(base64_decode(strtr($payload, '-_', '+/')), true)['mercure']['publish']);
    }

    public function testReadingAPageSendsNothing(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());
        $this->client->request('GET', '/tickets');
        $this->useHub(new MockResponse('urn:uuid:1'));
        $this->client->request('GET', '/tickets');
        self::assertSame([], $this->sent);
    }

    public function testABrokenHubNeverBlocksTheWork(): void
    {
        $technician = UserFactory::new()->technician()->create();
        $ticket = TicketFactory::createOne(['status' => Status::NOUVEAU, 'assignedTo' => null]);
        $this->client->loginUser($technician);
        $token = $this->token($ticket);
        $this->useHub(new MockResponse('', ['error' => 'Connection refused']));

        $this->postJson('/tickets/'.$ticket->getId().'/take', ['_token' => $token]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->sent);
        self::assertSame($technician->getId(), $this->reload($ticket)->getAssignedTo()->getId());
    }

    /** Same services as in config/services.yaml, with a fake HTTP client. */
    private function useHub(MockResponse $answer): void
    {
        // New container: a service already used cannot be replaced
        $this->client->getKernel()->shutdown();
        $this->client->getKernel()->boot();
        $this->client->disableReboot();
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($answer) {
            $this->sent[] = ['url' => $url, 'body' => $options['body'], 'token' => substr($options['normalized_headers']['authorization'][0], \strlen('Authorization: Bearer '))];

            return $answer;
        });
        $url = 'http://hub.test/.well-known/mercure';
        $hub = new Hub($url, new HubToken('secret'), httpClient: $http, protocolVersion: ProtocolVersion::Legacy);
        self::getContainer()->set(LiveUpdates::class, new LiveUpdates($hub, new NullLogger(), $url));
    }
}
