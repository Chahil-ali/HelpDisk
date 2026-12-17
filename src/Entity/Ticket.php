<?php

namespace App\Entity;

use App\Enum\Priority;
use App\Enum\Status;
use App\Repository\TicketRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: TicketRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(fields: ['status', 'priority'], name: 'idx_ticket_status_priority')]
#[ORM\Index(fields: ['createdAt'], name: 'idx_ticket_created')]
#[ORM\Index(fields: ['dueAt'], name: 'idx_ticket_due')]
class Ticket
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** Human-readable number, e.g. HD-2026-0001. Set by the TicketCreator service. */
    #[ORM\Column(length: 20, unique: true)]
    private ?string $reference = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Donnez un titre au problème.')]
    #[Assert\Length(min: 5, max: 120)]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Décrivez le problème en une phrase ou deux.')]
    #[Assert\Length(min: 10, max: 5000)]
    private ?string $description = null;

    /** 1 = one person, 2 = a department, 3 = the whole company */
    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\NotNull, Assert\Range(min: 1, max: 3)]
    private ?int $impact = 1;

    /** 1 = can wait, 2 = annoying, 3 = blocking */
    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\NotNull, Assert\Range(min: 1, max: 3)]
    private ?int $urgency = 1;

    #[ORM\Column(type: Types::SMALLINT, enumType: Priority::class)]
    private Priority $priority = Priority::BASSE;

    /** true when the manager replaced the calculated priority */
    #[ORM\Column]
    private bool $priorityOverridden = false;

    /** Only changed by the "ticket" workflow (config/packages/workflow.yaml) */
    #[ORM\Column(length: 20, enumType: Status::class)]
    private Status $status = Status::NOUVEAU;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Choisissez une catégorie.')]
    private ?Category $category = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Choisissez le service concerné.')]
    private ?Department $department = null;

    /** Where the problem is: places the marker in the 3D building */
    #[ORM\Column]
    #[Assert\NotNull(message: 'Indiquez le numéro du bureau.'), Assert\Positive]
    private ?int $deskNumber = 1;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $createdBy = null;

    #[ORM\ManyToOne]
    private ?User $assignedTo = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $firstResponseAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $resolvedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    /** SLA deadline, calculated from the priority */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dueAt = null;

    /** @var Collection<int, Comment> */
    #[ORM\OneToMany(targetEntity: Comment::class, mappedBy: 'ticket', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $comments;

    /** @var Collection<int, TicketHistory> */
    #[ORM\OneToMany(targetEntity: TicketHistory::class, mappedBy: 'ticket', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'DESC', 'id' => 'DESC'])]
    private Collection $history;

    public function __construct()
    {
        $this->comments = new ArrayCollection();
        $this->history = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    /** The desk must exist on the chosen floor. */
    #[Assert\Callback]
    public function validateDesk(ExecutionContextInterface $context): void
    {
        if (null !== $this->department && $this->deskNumber > $this->department->getDesks()) {
            $context->buildViolation('Le service {{ name }} n\'a que {{ desks }} bureaux.')
                ->setParameter('{{ name }}', (string) $this->department->getName())
                ->setParameter('{{ desks }}', (string) $this->department->getDesks())
                ->atPath('deskNumber')
                ->addViolation();
        }
    }

    /** Still open and past its deadline. */
    public function isOverdue(?\DateTimeImmutable $now = null): bool
    {
        return $this->status->isOpen() && null !== $this->dueAt && $this->dueAt < ($now ?? new \DateTimeImmutable());
    }

    /** For a solved ticket: was it solved before the deadline? */
    public function isSlaMet(): bool
    {
        return null !== $this->resolvedAt && null !== $this->dueAt && $this->resolvedAt <= $this->dueAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStatus(): Status
    {
        return $this->status;
    }

    /**
     * Called by the Workflow component, which converts its place name to the enum.
     *
     * @param array<string, mixed> $context
     */
    public function setStatus(Status $status, array $context = []): static
    {
        $this->status = $status;

        return $this;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(string $reference): static
    {
        $this->reference = $reference;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getImpact(): ?int
    {
        return $this->impact;
    }

    public function setImpact(?int $impact): static
    {
        $this->impact = $impact;

        return $this;
    }

    public function getUrgency(): ?int
    {
        return $this->urgency;
    }

    public function setUrgency(?int $urgency): static
    {
        $this->urgency = $urgency;

        return $this;
    }

    public function getPriority(): Priority
    {
        return $this->priority;
    }

    public function setPriority(Priority $priority): static
    {
        $this->priority = $priority;

        return $this;
    }

    public function isPriorityOverridden(): bool
    {
        return $this->priorityOverridden;
    }

    public function setPriorityOverridden(bool $priorityOverridden): static
    {
        $this->priorityOverridden = $priorityOverridden;

        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getDepartment(): ?Department
    {
        return $this->department;
    }

    public function setDepartment(?Department $department): static
    {
        $this->department = $department;

        return $this;
    }

    public function getDeskNumber(): ?int
    {
        return $this->deskNumber;
    }

    public function setDeskNumber(?int $deskNumber): static
    {
        $this->deskNumber = $deskNumber;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): static
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function getAssignedTo(): ?User
    {
        return $this->assignedTo;
    }

    public function setAssignedTo(?User $assignedTo): static
    {
        $this->assignedTo = $assignedTo;

        return $this;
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

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    public function getFirstResponseAt(): ?\DateTimeImmutable
    {
        return $this->firstResponseAt;
    }

    public function setFirstResponseAt(?\DateTimeImmutable $firstResponseAt): static
    {
        $this->firstResponseAt = $firstResponseAt;

        return $this;
    }

    public function getResolvedAt(): ?\DateTimeImmutable
    {
        return $this->resolvedAt;
    }

    public function setResolvedAt(?\DateTimeImmutable $resolvedAt): static
    {
        $this->resolvedAt = $resolvedAt;

        return $this;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function setClosedAt(?\DateTimeImmutable $closedAt): static
    {
        $this->closedAt = $closedAt;

        return $this;
    }

    public function getDueAt(): ?\DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function setDueAt(?\DateTimeImmutable $dueAt): static
    {
        $this->dueAt = $dueAt;

        return $this;
    }

    /** @return Collection<int, Comment> */
    public function getComments(): Collection
    {
        return $this->comments;
    }

    public function addComment(Comment $comment): static
    {
        if (!$this->comments->contains($comment)) {
            $this->comments->add($comment);
            $comment->setTicket($this);
        }

        return $this;
    }

    /** @return Collection<int, TicketHistory> */
    public function getHistory(): Collection
    {
        return $this->history;
    }

    public function addHistory(TicketHistory $entry): static
    {
        if (!$this->history->contains($entry)) {
            $this->history->add($entry);
            $entry->setTicket($this);
        }

        return $this;
    }

    public function __toString(): string
    {
        return $this->reference.' '.$this->title;
    }
}
