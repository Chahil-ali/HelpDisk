<?php

namespace App\Entity;

use App\Repository\DepartmentRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** A department = one floor of the 3D building. */
#[ORM\Entity(repositoryClass: DepartmentRepository::class)]
#[UniqueEntity('name', message: 'Ce service existe déjà.')]
#[UniqueEntity('floor', message: 'Cet étage est déjà occupé par un autre service.')]
class Department
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80, unique: true)]
    #[Assert\NotBlank, Assert\Length(max: 80)]
    private ?string $name = null;

    #[ORM\Column(unique: true)]
    #[Assert\NotNull, Assert\Range(min: 0, max: 20)]
    private ?int $floor = null;

    #[ORM\Column]
    #[Assert\NotNull, Assert\Range(min: 1, max: 24)]
    private ?int $desks = 6;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getFloor(): ?int
    {
        return $this->floor;
    }

    public function setFloor(?int $floor): static
    {
        $this->floor = $floor;

        return $this;
    }

    public function getDesks(): ?int
    {
        return $this->desks;
    }

    public function setDesks(?int $desks): static
    {
        $this->desks = $desks;

        return $this;
    }

    public function getFloorLabel(): string
    {
        return match ($this->floor) {
            0 => 'Rez-de-chaussée',
            1 => '1er étage',
            default => $this->floor.'e étage',
        };
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }
}
