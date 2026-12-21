<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')] // "user" is a reserved word in several databases
#[UniqueEntity('email', message: 'Cette adresse est déjà utilisée.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    public const ROLE_USER = 'ROLE_USER';
    public const ROLE_TECH = 'ROLE_TECH';
    public const ROLE_ADMIN = 'ROLE_ADMIN';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank, Assert\Email, Assert\Length(max: 180)]
    private ?string $email = null;

    /** @var list<string> */
    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column]
    private ?string $password = null;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank, Assert\Length(max: 60)]
    private ?string $firstName = null;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank, Assert\Length(max: 60)]
    private ?string $lastName = null;

    #[ORM\ManyToOne]
    private ?Department $department = null;

    /** Color of the technician's metro line and 3D avatar */
    #[ORM\Column(length: 7)]
    #[Assert\NotBlank, Assert\Regex('/^#[0-9a-fA-F]{6}$/', message: 'Choisissez une couleur au format #rrggbb.')]
    private ?string $avatarColor = '#5b6875';

    /** @var Collection<int, Category> Technicians only: used by the AutoAssigner */
    #[ORM\ManyToMany(targetEntity: Category::class)]
    private Collection $specialties;

    /** false = absent: the AutoAssigner skips this technician */
    #[ORM\Column]
    private bool $isAvailable = true;

    /** false = the account can no longer log in */
    #[ORM\Column]
    private bool $isActive = true;

    /** Used by the AutoAssigner to break ties (round robin) */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastAssignedAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->specialties = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        // Every account is at least an employee
        return array_values(array_unique([...$this->roles, self::ROLE_USER]));
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): static
    {
        $this->roles = array_values($roles);

        return $this;
    }

    /** The single role shown and edited in the admin form. */
    public function getMainRole(): string
    {
        return match (true) {
            \in_array(self::ROLE_ADMIN, $this->roles, true) => self::ROLE_ADMIN,
            \in_array(self::ROLE_TECH, $this->roles, true) => self::ROLE_TECH,
            default => self::ROLE_USER,
        };
    }

    public function setMainRole(?string $role): static
    {
        return $this->setRoles(null === $role || self::ROLE_USER === $role ? [] : [$role]);
    }

    public function getRoleLabel(): string
    {
        return match ($this->getMainRole()) {
            self::ROLE_ADMIN => 'Responsable',
            self::ROLE_TECH => 'Technicien',
            default => 'Employé',
        };
    }

    public function isTechnician(): bool
    {
        return self::ROLE_TECH === $this->getMainRole();
    }

    public function getFullName(): string
    {
        return trim($this->firstName.' '.$this->lastName);
    }

    public function getInitials(): string
    {
        return mb_strtoupper(mb_substr((string) $this->firstName, 0, 1).mb_substr((string) $this->lastName, 0, 1));
    }

    /** Required by UserInterface until Symfony 8. Nothing sensitive is kept in this object. */
    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }

    /**
     * Called on every request with the account as it is now in the database.
     * false = log out: a disabled account, a new role or a new password takes effect at once.
     */
    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self
            && $user->isActive()
            && $user->getUserIdentifier() === $this->getUserIdentifier()
            && $user->getPassword() === $this->password
            && $user->getRoles() === $this->getRoles();
    }

    /** @return Collection<int, Category> */
    public function getSpecialties(): Collection
    {
        return $this->specialties;
    }

    public function addSpecialty(Category $specialty): static
    {
        if (!$this->specialties->contains($specialty)) {
            $this->specialties->add($specialty);
        }

        return $this;
    }

    public function removeSpecialty(Category $specialty): static
    {
        $this->specialties->removeElement($specialty);

        return $this;
    }

    public function hasSpecialty(?Category $category): bool
    {
        return null !== $category && $this->specialties->contains($category);
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): static
    {
        $this->lastName = $lastName;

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

    public function getAvatarColor(): ?string
    {
        return $this->avatarColor;
    }

    public function setAvatarColor(?string $avatarColor): static
    {
        $this->avatarColor = $avatarColor;

        return $this;
    }

    public function isAvailable(): bool
    {
        return $this->isAvailable;
    }

    public function setIsAvailable(bool $isAvailable): static
    {
        $this->isAvailable = $isAvailable;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function getLastAssignedAt(): ?\DateTimeImmutable
    {
        return $this->lastAssignedAt;
    }

    public function setLastAssignedAt(?\DateTimeImmutable $lastAssignedAt): static
    {
        $this->lastAssignedAt = $lastAssignedAt;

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

    public function __toString(): string
    {
        return $this->getFullName();
    }
}
