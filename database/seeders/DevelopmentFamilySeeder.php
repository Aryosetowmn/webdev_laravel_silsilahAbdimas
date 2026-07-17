<?php

namespace Database\Seeders;

use App\Services\FamilyTreeDatasetImporter;
use Illuminate\Database\Seeder;
use RuntimeException;

class DevelopmentFamilySeeder extends Seeder
{
    public function run(FamilyTreeDatasetImporter $importer): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException(
                'Synthetic family seed hanya boleh dijalankan pada APP_ENV=local atau testing.'
            );
        }

        if (strtolower(trim((string) config('family_tree.seed_mode', 'none'))) !== 'synthetic') {
            throw new RuntimeException(
                'Synthetic family seed hanya dapat dijalankan saat FAMILY_SEED_MODE=synthetic.'
            );
        }

        $importer->import($this->dataset());

        $this->command?->info(
            'Synthetic family dataset berhasil diimpor. Gunakan NIT DEMO-ROOT-1 atau DEMO-CHILD-1 untuk login lokal.'
        );
    }

    private function dataset(): array
    {
        return [
            'schema_version' => 1,
            'source' => 'development_seed',
            'verification_status' => 'unverified',
            'roots' => [
                [
                    'family_tree_id' => '9000',
                    'nit' => 'DEMO-ROOT-1',
                    'full_name' => 'Demo Family Root',
                    'source_page' => 'synthetic',
                    'marriages' => [
                        [
                            'marriage_order' => 1,
                            'source_page' => 'synthetic',
                            'spouse' => [
                                'full_name' => 'Demo External Spouse',
                                'source_page' => 'synthetic',
                            ],
                            'children' => [
                                [
                                    'child_order' => 1,
                                    'nit' => 'DEMO-CHILD-1',
                                    'full_name' => 'Demo Family Child',
                                    'source_page' => 'synthetic',
                                    'marriages' => [],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
