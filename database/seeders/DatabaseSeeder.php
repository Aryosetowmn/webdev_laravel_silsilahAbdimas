<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $mode = strtolower(trim((string) config('family_tree.seed_mode', 'none')));

        match ($mode) {
            'synthetic' => $this->call(DevelopmentFamilySeeder::class),
            'private' => $this->call(PrivateFamilyTreeSeeder::class),
            'none' => $this->command?->info(
                'Family seed mode "none": tidak ada data keluarga yang diimpor.'
            ),
            default => throw new RuntimeException(
                'FAMILY_SEED_MODE tidak valid. Gunakan synthetic, private, atau none.'
            ),
        };
    }
}
