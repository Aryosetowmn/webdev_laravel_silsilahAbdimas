<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! (bool) config('family_tree.private_seed.enabled')) {
            $this->command?->warn(
                'Private family seed dinonaktifkan. Atur FAMILY_PRIVATE_SEED_ENABLED=true hanya di .env lokal.'
            );

            return;
        }

        $this->call(PrivateFamilyTreeSeeder::class);
    }
}
