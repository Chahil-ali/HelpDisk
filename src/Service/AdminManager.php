<?php

namespace App\Service;

use App\Entity\Category;
use App\Entity\Comment;
use App\Entity\Department;
use App\Entity\Ticket;
use App\Entity\TicketHistory;
use App\Entity\User;
use App\Enum\Status;
use App\Exception\AdminActionRefused;
use App\Repository\TicketRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Saves and deletes users, departments and categories without ever breaking a ticket. */
final class AdminManager
{
    /** Where each entity is used: class => property. Something used cannot be deleted. */
    private const USAGES = [
        User::class => [Ticket::class => ['createdBy', 'assignedTo'], Comment::class => ['author'], TicketHistory::class => ['actor']],
        Department::class => [Ticket::class => ['department'], User::class => ['department']],
        Category::class => [Ticket::class => ['category']],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TicketRepository $tickets,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    /** @param string|null $plainPassword null = keep the current password */
    public function saveUser(User $user, ?string $plainPassword): void
    {
        // Open tickets need an active technician: otherwise they would disappear from the metro lines
        if (null !== $user->getId() && (!$user->isActive() || !$user->isTechnician())) {
            $open = $this->tickets->count(['assignedTo' => $user, 'status' => Status::open()]);
            if ($open > 0) {
                throw new AdminActionRefused(\sprintf('%s a encore %d ticket%s ouvert%s. Réassignez-les d\'abord, ou marquez cette personne comme absente.', $user->getFullName(), $open, $open > 1 ? 's' : '', $open > 1 ? 's' : ''));
            }
        }
        // Specialties only mean something for a technician
        if (!$user->isTechnician()) {
            $user->getSpecialties()->clear();
        }
        if (null !== $plainPassword) {
            $user->setPassword($this->hasher->hashPassword($user, $plainPassword));
        }
        $this->save($user);
    }

    /**
     * Forgets the values of a refused form. Without this, managers who mistype their own e-mail
     * would be logged out: the session would keep an account that does not match the database.
     */
    public function discard(User $user): void
    {
        if (null !== $user->getId()) {
            $this->em->refresh($user);
        }
    }

    public function save(object $entity): void
    {
        $this->em->persist($entity);
        $this->em->flush();
    }

    public function delete(User|Department|Category $entity): void
    {
        foreach (self::USAGES[$this->em->getClassMetadata($entity::class)->getName()] as $class => $properties) {
            foreach ($properties as $property) {
                if ($this->em->getRepository($class)->count([$property => $entity]) > 0) {
                    throw new AdminActionRefused(match (true) {
                        $entity instanceof User => \sprintf('%s a déjà travaillé sur des tickets. Désactivez le compte au lieu de le supprimer.', $entity->getFullName()),
                        $entity instanceof Department => \sprintf('Le service « %s » contient encore des tickets ou des utilisateurs.', $entity->getName()),
                        default => \sprintf('La catégorie « %s » est utilisée par des tickets.', $entity->getName()),
                    });
                }
            }
        }
        $this->em->remove($entity);
        $this->em->flush();
    }
}
