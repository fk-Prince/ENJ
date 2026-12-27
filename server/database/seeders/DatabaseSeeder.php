<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Only the admin and the branches for now. SampleSeeder is not run here. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([AdminSeeder::class, SchoolSeeder::class]);
    }
}
