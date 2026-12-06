<?php

namespace Modules\Adverts\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Adverts\database\seeders\ElektronikaSeeder;
use Modules\Adverts\database\seeders\KosmetikaSeeder;
use Modules\Adverts\database\seeders\NedvizhimostSeeder;

class AdvertsDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            ElektronikaSeeder::class,
			KosmetikaSeeder::class,
			NedvizhimostSeeder::class,
        ]);
    }
}
