<?php

namespace App\Factory;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<User> */
final class UserFactory extends PersistentObjectFactory
{
    public const PASSWORD = 'password';

    /** Hashing is slow on purpose, so the demo password is hashed only once. */
    private static ?string $hash = null;

    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public static function class(): string
    {
        return User::class;
    }

    protected function defaults(): array
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            'avatarColor' => '#5b6875',
            'roles' => [],
            'password' => self::$hash ??= $this->hasher->hashPassword(new User(), self::PASSWORD),
        ];
    }

    public function technician(): self
    {
        return $this->with(['roles' => [User::ROLE_TECH]]);
    }

    public function admin(): self
    {
        return $this->with(['roles' => [User::ROLE_ADMIN]]);
    }
}
