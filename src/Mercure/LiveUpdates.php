<?php

namespace App\Mercure;

use App\Event\TicketChanged;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Optional: tells every open page that the tickets have changed, through a Mercure hub.
 * The message contains no data. Each page then asks Symfony for what its user is allowed to see.
 */
final class LiveUpdates
{
    public const TOPIC = 'helpdesk/tickets';

    private bool $changed = false;

    public function __construct(
        private readonly HubInterface $hub,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(MERCURE_URL)%')] private readonly string $url,
    ) {
    }

    #[AsEventListener]
    public function onTicketChanged(TicketChanged $event): void
    {
        $this->changed = true;
    }

    /** After the answer: one message, even when ten tickets were assigned at once. */
    #[AsEventListener]
    public function onTerminate(TerminateEvent $event): void
    {
        if (!$this->changed || '' === $this->url) {
            return;
        }
        $this->changed = false;
        try {
            $this->hub->publish(new Update(self::TOPIC, '{}'));
        } catch (\Throwable $e) {
            // The ticket is already saved. Without the hub, the pages still refresh every 30 seconds
            $this->logger->warning('The Mercure hub did not answer.', ['exception' => $e]);
        }
    }
}
