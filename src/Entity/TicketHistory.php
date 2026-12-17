<?php

namespace App\Entity;

use App\Enum\HistoryAction;
use App\Repository\TicketHistoryRepository;
use Doctrine\ORM\Mapping as ORM;

/** One line of the activity log of a ticket. Never edited, only added. */
#[ORM\Entity(repositoryClass: TicketHistoryRepository::class)]
class TicketHistory
{
    /** newValue of a COMMENTED line when the comment is an internal note */
    public const INTERNAL_NOTE = 'note interne';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'history')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Ticket $ticket = null;

    /** null = the system itself (automatic assignment on creation) */
    #[ORM\ManyToOne]
    private ?User $actor = null;

    #[ORM\Column(length: 30, enumType: HistoryAction::class)]
    private HistoryAction $action;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $oldValue = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $newValue = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(HistoryAction $action = HistoryAction::CREATED, ?User $actor = null, ?string $oldValue = null, ?string $newValue = null)
    {
        $this->action = $action;
        $this->actor = $actor;
        $this->oldValue = $oldValue;
        $this->newValue = $newValue;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTicket(): ?Ticket
    {
        return $this->ticket;
    }

    public function setTicket(?Ticket $ticket): static
    {
        $this->ticket = $ticket;

        return $this;
    }

    public function getActor(): ?User
    {
        return $this->actor;
    }

    public function getAction(): HistoryAction
    {
        return $this->action;
    }

    public function getOldValue(): ?string
    {
        return $this->oldValue;
    }

    public function getNewValue(): ?string
    {
        return $this->newValue;
    }

    /** Lines about internal notes are hidden from employees. */
    public function isInternal(): bool
    {
        return HistoryAction::COMMENTED === $this->action && self::INTERNAL_NOTE === $this->newValue;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }
}
