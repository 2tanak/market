<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Adverts\database\seeders\AdvertsDatabaseSeeder;
use Modules\Auth\database\seeders\AuthDatabaseSeeder;
use Modules\Blog\database\seeders\BlogDatabaseSeeder;
use Modules\Chat\database\seeders\ChatDatabaseSeeder;
use Modules\Entity\database\seeders\EntityDatabaseSeeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            AuthDatabaseSeeder::class,
            BlogDatabaseSeeder::class,
            AdvertsDatabaseSeeder::class,
            ChatDatabaseSeeder::class,
			EntityDatabaseSeeder::class,
        ]);
    }
}
