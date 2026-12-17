<?php

namespace App\DataFixtures;

use App\Entity\Category;
use App\Entity\Comment;
use App\Entity\Department;
use App\Entity\Ticket;
use App\Entity\TicketHistory;
use App\Entity\User;
use App\Enum\HistoryAction;
use App\Enum\Status;
use App\Factory\CategoryFactory;
use App\Factory\DepartmentFactory;
use App\Factory\TicketFactory;
use App\Factory\UserFactory;
use App\Service\PriorityCalculator;
use App\Service\ReferenceGenerator;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * Demo data: 5 departments, 15 accounts and 60 tickets spread over the last 30 days.
 * Dates are relative to "now", so the demo always looks fresh.
 */
final class AppFixtures extends Fixture
{
    private const INTERNAL_NOTES = [
        'Même panne le mois dernier sur ce poste : à surveiller.',
        'Garantie encore valable jusqu\'en mars.',
        'Penser à mettre à jour la fiche d\'inventaire.',
        'Déjà vu deux fois cette semaine, peut-être un problème plus large.',
    ];

    private const THANKS = ['Parfait, merci beaucoup !', 'Ça marche, merci pour la rapidité.', 'C\'est bon de mon côté, vous pouvez fermer.', 'Merci, tout est rentré dans l\'ordre.'];

    /** @var array<string, Department> */
    private array $departments = [];
    /** @var array<string, Category> */
    private array $categories = [];
    /** @var list<User> */
    private array $technicians = [];
    /** @var list<User> */
    private array $employees = [];
    private User $admin;
    private \DateTimeImmutable $now;
    /** @var array<string, true> desks already used by an open ticket */
    private array $usedDesks = [];

    public function __construct(private readonly PriorityCalculator $priorities)
    {
    }

    public function load(ObjectManager $manager): void
    {
        mt_srand(2026); // same "random" data every time
        $this->now = new \DateTimeImmutable();

        $this->loadReferenceData();
        $this->loadUsers();

        // Plan every ticket first, then sort by date: references follow the creation order
        $plans = array_map($this->plan(...), TicketCatalog::TICKETS);
        usort($plans, static fn (array $a, array $b) => $a['created'] <=> $b['created']);

        $numbers = [];
        foreach ($plans as $plan) {
            $year = (int) $plan['created']->format('Y');
            $numbers[$year] = ($numbers[$year] ?? 0) + 1;
            $this->createTicket($plan, ReferenceGenerator::format($year, $numbers[$year]));
        }

        $manager->flush();
    }

    private function loadReferenceData(): void
    {
        foreach ([
            'AC' => ['Accueil', 0, 6], 'CO' => ['Comptabilité', 1, 10], 'RH' => ['Ressources Humaines', 2, 10],
            'IN' => ['Informatique', 3, 10], 'DI' => ['Direction', 4, 8],
        ] as $code => [$name, $floor, $desks]) {
            $this->departments[$code] = DepartmentFactory::createOne(['name' => $name, 'floor' => $floor, 'desks' => $desks]);
        }

        foreach ([
            'MAT' => ['Matériel', '🖥️'], 'LOG' => ['Logiciel', '🧩'], 'NET' => ['Réseau / Internet', '🌐'],
            'CPT' => ['Compte & mot de passe', '🔑'], 'IMP' => ['Imprimante', '🖨️'], 'AUT' => ['Autre', '🧰'],
        ] as $code => [$name, $icon]) {
            $this->categories[$code] = CategoryFactory::createOne(['name' => $name, 'icon' => $icon]);
        }
    }

    private function loadUsers(): void
    {
        $this->admin = UserFactory::new()->admin()->create([
            'email' => 'admin@helpdesk.test', 'firstName' => 'Claire', 'lastName' => 'Fontaine',
            'department' => $this->departments['IN'], 'avatarColor' => '#6d28d9',
        ]);

        foreach ([
            ['Karim', 'Benali', '#0e7490', ['NET', 'MAT'], true],
            ['Julie', 'Morel', '#be185d', ['LOG', 'CPT'], true],
            ['Thomas', 'Girard', '#4d7c0f', ['IMP', 'MAT', 'AUT'], true],
            ['Sofia', 'Costa', '#b45309', ['NET'], false], // absent: the AutoAssigner must skip her line
        ] as $i => [$first, $last, $color, $specialties, $available]) {
            $this->technicians[] = UserFactory::new()->technician()->create([
                'email' => \sprintf('tech%d@helpdesk.test', $i + 1), 'firstName' => $first, 'lastName' => $last,
                'department' => $this->departments['IN'], 'avatarColor' => $color, 'isAvailable' => $available,
                'specialties' => array_map(fn (string $code) => $this->categories[$code], $specialties),
            ]);
        }

        foreach ([
            ['Nadia', 'Lambert', 'CO'], ['Paul', 'Renaud', 'RH'], ['Léa', 'Marchand', 'AC'], ['Hugo', 'Petit', 'DI'], ['Inès', 'Roussel', 'CO'],
            ['Marc', 'Dubois', 'IN'], ['Chloé', 'Perrin', 'RH'], ['Youssef', 'Amrani', 'DI'], ['Emma', 'Leroy', 'AC'], ['Antoine', 'Faure', 'IN'],
        ] as $i => [$first, $last, $department]) {
            $this->employees[] = UserFactory::createOne([
                'email' => \sprintf('user%d@helpdesk.test', $i + 1), 'firstName' => $first, 'lastName' => $last,
                'department' => $this->departments[$department],
                'avatarColor' => ['#1d4ed8', '#9d174d', '#15803d', '#c2410c', '#5b21b6'][$i % 5],
            ]);
        }
    }

    /**
     * Chooses consistent dates for one line of the catalogue:
     * created < assigned < started < resolved < closed < now.
     *
     * @return array<string, mixed>
     */
    private function plan(array $line): array
    {
        static $resolvedToday = 0;
        [$status, $late, $category, $department, $impact, $urgency, $title, $description, $message] = $line;
        $status = Status::from($status);
        $sla = $this->priorities->calculate($impact, $urgency)->slaHours() * 60; // minutes
        $plan = compact('status', 'category', 'department', 'impact', 'urgency', 'title', 'description', 'message');

        if ($status->isOpen()) {
            $age = (int) ($sla * ($late ? $this->between(1.15, 1.9) : $this->between(.08, .8)));
            $plan['created'] = $this->now->modify("-$age minutes");
            $plan['started'] = $plan['created']->modify(\sprintf('+%d minutes', (int) ($age * $this->between(.1, .4))));
            $plan['waiting'] = $plan['started']->modify(\sprintf('+%d minutes', (int) ($age * $this->between(.1, .4))));

            return $plan;
        }

        $duration = (int) ($sla * ($late ? $this->between(1.15, 1.5) : $this->between(.12, .75)));
        if (Status::RESOLU === $status) {
            // The first five were solved today, so the "résolus aujourd'hui" counter is alive
            $sinceMidnight = (int) (($this->now->getTimestamp() - $this->now->modify('midnight')->getTimestamp()) / 60);
            $ago = ++$resolvedToday <= 5 ? mt_rand(0, max(0, $sinceMidnight - 1)) : mt_rand(26 * 60, 4 * 1440);
            $plan['resolved'] = $this->now->modify("-$ago minutes");
            $plan['created'] = $plan['resolved']->modify("-$duration minutes");
        } else {
            // Old enough to be resolved (duration) and confirmed (at most 2 days later) before now
            $plan['created'] = $this->now->modify(\sprintf('-%d minutes', mt_rand($duration + 2 * 1440, 29 * 1440)));
            $plan['resolved'] = $plan['created']->modify("+$duration minutes");
            $plan['closed'] = $plan['resolved']->modify(\sprintf('+%d minutes', mt_rand(40, 1800)));
        }
        $plan['started'] = $plan['created']->modify(\sprintf('+%d minutes', (int) ($duration * $this->between(.08, .35))));

        return $plan;
    }

    /** @param array<string, mixed> $plan */
    private function createTicket(array $plan, string $reference): void
    {
        $status = $plan['status'];
        $category = $this->categories[$plan['category']];
        $department = $this->departments[$plan['department']];
        $author = $this->pick(array_filter($this->employees, static fn (User $u) => $u->getDepartment() === $department));

        // 2 NOUVEAU tickets out of 11 are already assigned but not started
        $assigned = Status::NOUVEAU !== $status || \in_array($plan['title'], ['Scan vers e-mail : pièce jointe vide', 'Extension de navigateur bloquée par la politique'], true);
        $technician = $assigned ? $this->chooseTechnician($category) : null;
        $started = Status::NOUVEAU === $status ? null : $plan['started'];

        /** @var Ticket $ticket */
        $ticket = TicketFactory::createOne([
            'reference' => $reference,
            'title' => $plan['title'], 'description' => $plan['description'],
            'impact' => $plan['impact'], 'urgency' => $plan['urgency'],
            'category' => $category, 'department' => $department, 'deskNumber' => $this->chooseDesk($plan['department'], $status),
            'createdBy' => $author, 'assignedTo' => $technician, 'status' => $status,
            'createdAt' => $plan['created'],
            'updatedAt' => $plan['closed'] ?? $plan['resolved'] ?? $started ?? $plan['created'],
            'firstResponseAt' => $started, 'resolvedAt' => $plan['resolved'] ?? null, 'closedAt' => $plan['closed'] ?? null,
        ]);

        $this->log($ticket, HistoryAction::CREATED, $author, null, null, $plan['created']);
        if (null === $technician) {
            return;
        }

        $assignedAt = ($started ?? $plan['started'])->modify('-2 minutes');
        $this->log($ticket, HistoryAction::ASSIGNED, mt_rand(0, 2) ? $this->admin : $technician, null, $technician->getFullName(), $assignedAt);
        if ($assignedAt > ($technician->getLastAssignedAt() ?? new \DateTimeImmutable('@0'))) {
            $technician->setLastAssignedAt($assignedAt);
        }
        if (null === $started) {
            return;
        }

        $this->log($ticket, HistoryAction::STATUS_CHANGED, $technician, Status::NOUVEAU->label(), Status::EN_COURS->label(), $started);
        if (0 === mt_rand(0, 2)) {
            $this->comment($ticket, $technician, $this->pick(self::INTERNAL_NOTES), $started->modify('+3 minutes'), true);
        }

        if (Status::EN_COURS === $status) {
            $this->comment($ticket, $technician, $plan['message'], $started->modify('+5 minutes'));
        } elseif (Status::EN_ATTENTE === $status) {
            $this->comment($ticket, $technician, $plan['message'], $plan['waiting']);
            $this->log($ticket, HistoryAction::STATUS_CHANGED, $technician, Status::EN_COURS->label(), Status::EN_ATTENTE->label(), $plan['waiting']);
        } else {
            $this->comment($ticket, $technician, $plan['message'], $plan['resolved']);
            $this->log($ticket, HistoryAction::STATUS_CHANGED, $technician, Status::EN_COURS->label(), Status::RESOLU->label(), $plan['resolved']);
        }

        if (Status::FERME === $status) {
            $this->comment($ticket, $author, $this->pick(self::THANKS), $plan['closed']->modify('-1 minute'));
            $this->log($ticket, HistoryAction::STATUS_CHANGED, $author, Status::RESOLU->label(), Status::FERME->label(), $plan['closed']);
        }
    }

    private function log(Ticket $ticket, HistoryAction $action, User $actor, ?string $old, ?string $new, \DateTimeImmutable $at): void
    {
        $ticket->addHistory((new TicketHistory($action, $actor, $old, $new))->setCreatedAt($at));
    }

    private function comment(Ticket $ticket, User $author, string $content, \DateTimeImmutable $at, bool $internal = false): void
    {
        $ticket->addComment((new Comment())->setAuthor($author)->setContent($content)->setIsInternal($internal)->setCreatedAt($at));
        if ($internal) {
            $this->log($ticket, HistoryAction::COMMENTED, $author, null, TicketHistory::INTERNAL_NOTE, $at);
        }
    }

    /** Usually a specialist of the category. */
    private function chooseTechnician(Category $category): User
    {
        $specialists = array_filter($this->technicians, static fn (User $t) => $t->hasSpecialty($category));

        return $this->pick(mt_rand(0, 4) ? $specialists : $this->technicians);
    }

    /** Two open tickets never share a desk, so each 3D marker stays visible. */
    private function chooseDesk(string $code, Status $status): int
    {
        do {
            $desk = mt_rand(1, $this->departments[$code]->getDesks());
        } while ($status->isOpen() && isset($this->usedDesks["$code-$desk"]));
        if ($status->isOpen()) {
            $this->usedDesks["$code-$desk"] = true;
        }

        return $desk;
    }

    private function between(float $min, float $max): float
    {
        return $min + ($max - $min) * mt_rand() / mt_getrandmax();
    }

    private function pick(array $items): mixed
    {
        $items = array_values($items);

        return $items[mt_rand(0, \count($items) - 1)];
    }
}
