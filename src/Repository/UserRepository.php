<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 *
 * @implements PasswordUpgraderInterface<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /** Active technicians. Roles are stored as JSON, so a LIKE on the role name is enough. */
    public function techniciansQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.roles LIKE :tech')
            ->andWhere('u.isActive = true')
            ->setParameter('tech', '%"'.User::ROLE_TECH.'"%')
            ->orderBy('u.firstName', 'ASC')
            ->addOrderBy('u.id', 'ASC');
    }

    /** @return list<User> technicians with their specialties already loaded (no N+1) */
    public function findTechnicians(): array
    {
        return $this->techniciansQueryBuilder()
            ->leftJoin('u.specialties', 's')->addSelect('s')
            ->getQuery()->getResult();
    }

    /** @return list<User> one account per role, plus the other technicians (login page, dev mode) */
    public function findDemoAccounts(): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.email IN (:emails)')
            ->setParameter('emails', ['admin@helpdesk.test', 'tech1@helpdesk.test', 'tech2@helpdesk.test', 'user1@helpdesk.test'])
            ->orderBy('u.email', 'ASC')
            ->getQuery()->getResult();
    }

    /** Called by Symfony when the hashing algorithm of a password becomes outdated. */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(\sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->flush();
    }
}
