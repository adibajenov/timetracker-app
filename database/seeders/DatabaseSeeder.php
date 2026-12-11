<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database: the starting activities everywhere, and the demo people,
     * projects and time entries everywhere except in production.
     */
    public function run(): void
    {
        $this->call(ActivitySeeder::class);

        if (app()->isProduction()) {
            return;
        }

        $this->call(DemoDataSeeder::class);
    }
}
