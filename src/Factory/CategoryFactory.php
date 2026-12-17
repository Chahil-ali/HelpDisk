<?php

namespace App\Factory;

use App\Entity\Category;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Category> */
final class CategoryFactory extends PersistentObjectFactory
{
    private static int $number = 1;

    public static function class(): string
    {
        return Category::class;
    }

    protected function defaults(): array
    {
        return ['name' => 'Catégorie '.self::$number++, 'icon' => '🛠️'];
    }
}
