<?php

namespace App\Security;

use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\Status;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Every "who can do what on this ticket" rule is here.
 * Used with #[IsGranted], $this->isGranted() and is_granted() in Twig.
 *
 * @extends Voter<string, Ticket>
 */
final class TicketVoter extends Voter
{
    public const VIEW = 'VIEW';
    public const EDIT = 'EDIT';
    public const COMMENT = 'COMMENT';
    /** Choose the technician (manager) */
    public const ASSIGN = 'ASSIGN';
    /** "Prendre en charge" (technician) */
    public const TAKE = 'TAKE';
    /** Work steps: start, wait, resume, resolve */
    public const TRANSITION = 'TRANSITION';
    /** Final answer on a solved ticket: close, reopen */
    public const CONFIRM = 'CONFIRM';

    private const ATTRIBUTES = [self::VIEW, self::EDIT, self::COMMENT, self::ASSIGN, self::TAKE, self::TRANSITION, self::CONFIRM];

    public function __construct(private readonly RoleHierarchyInterface $roleHierarchy)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Ticket && \in_array($attribute, self::ATTRIBUTES, true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $roles = $this->roleHierarchy->getReachableRoleNames($token->getRoleNames());
        $isAdmin = \in_array(User::ROLE_ADMIN, $roles, true);
        $isTech = \in_array(User::ROLE_TECH, $roles, true);
        $isCreator = $subject->getCreatedBy() === $user;
        // A technician works on their own tickets and on those nobody has taken yet
        $isInTechScope = $isTech && (null === $subject->getAssignedTo() || $subject->getAssignedTo() === $user);
        $canView = $isAdmin || $isCreator || $isInTechScope;

        return match ($attribute) {
            self::VIEW => $canView,
            self::COMMENT => $canView && Status::FERME !== $subject->getStatus(),
            self::EDIT => Status::FERME !== $subject->getStatus()
                && ($isAdmin || ($isCreator && Status::NOUVEAU === $subject->getStatus())),
            self::ASSIGN => $isAdmin && $subject->getStatus()->isOpen(),
            self::TAKE => $isTech && !$isAdmin && null === $subject->getAssignedTo() && $subject->getStatus()->isOpen(),
            self::TRANSITION => $isAdmin || $isInTechScope,
            self::CONFIRM => $isAdmin || $isCreator,
        };
    }
}
