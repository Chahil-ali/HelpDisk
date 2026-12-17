<?php

namespace App\Factory;

use App\Entity\Department;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Department> */
final class DepartmentFactory extends PersistentObjectFactory
{
    private static int $floor = 0;

    public static function class(): string
    {
        return Department::class;
    }

    protected function defaults(): array
    {
        $floor = self::$floor++;

        return ['name' => 'Service '.$floor, 'floor' => $floor, 'desks' => 8];
    }
}
