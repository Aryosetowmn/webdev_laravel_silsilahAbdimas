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
            'schema_version' => 2,
            'source' => 'development_seed',
            'verification_status' => 'unverified',
            'roots' => [
                [
                    'family_tree_id' => '9000',
                    'nit' => 'DEMO-ROOT-1',
                    'full_name' => 'Demo Family Root',
                    'gender' => 'male',
                    'source_page' => 'synthetic',
                    'adopted_children' => [
                        [
                            'relationship_type' => 'adopted',
                            'lineage_order' => 2,
                            'nit' => 'DEMO-ADOPTED-1',
                            'full_name' => 'Demo Adopted Child Before Marriage',
                            'gender' => null,
                            'source_page' => 'synthetic',
                            'adopted_children' => [],
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => 'husband',
                                    'spouse_role' => 'wife',
                                    'source_page' => 'synthetic',
                                    'spouse' => [
                                        'full_name' => 'Demo Adopted Child Spouse',
                                        'gender' => null,
                                        'source_page' => 'synthetic',
                                    ],
                                    'children' => [
                                        [
                                            'relationship_type' => 'biological',
                                            'lineage_order' => 1,
                                            'child_order' => 1,
                                            'nit' => 'DEMO-ADOPTED-DESCENDANT-1',
                                            'full_name' => 'Demo Descendant of Adopted Child',
                                            'gender' => 'female',
                                            'source_page' => 'synthetic',
                                            'adopted_children' => [],
                                            'marriages' => [],
                                        ],
                                    ],
                                ],
                                [
                                    'marriage_order' => 2,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'source_page' => 'synthetic-legacy',
                                    'spouse' => [
                                        'full_name' => 'Demo Legacy Unclassified Spouse',
                                        'gender' => null,
                                        'source_page' => 'synthetic-legacy',
                                    ],
                                    'children' => [],
                                ],
                            ],
                        ],
                    ],
                    'marriages' => [
                        [
                            'marriage_order' => 1,
                            'member_role' => 'husband',
                            'spouse_role' => 'wife',
                            'source_page' => 'synthetic',
                            'spouse' => [
                                'full_name' => 'Demo External Spouse',
                                'gender' => 'female',
                                'source_page' => 'synthetic',
                            ],
                            'children' => [
                                [
                                    'relationship_type' => 'biological',
                                    'lineage_order' => 1,
                                    'child_order' => 1,
                                    'nit' => 'DEMO-CHILD-1',
                                    'full_name' => 'Demo Family Child',
                                    'gender' => 'male',
                                    'source_page' => 'synthetic',
                                    'adopted_children' => [],
                                    'marriages' => [],
                                ],
                                [
                                    'relationship_type' => 'adopted',
                                    'lineage_order' => 3,
                                    'child_order' => 2,
                                    'nit' => 'DEMO-COUPLE-ADOPTED-1',
                                    'full_name' => 'Demo Couple Adopted Child',
                                    'source_page' => 'synthetic',
                                    'adopted_children' => [],
                                    'marriages' => [],
                                ],
                            ],
                        ],
                        [
                            'marriage_order' => 2,
                            'member_role' => 'husband',
                            'spouse_role' => 'wife',
                            'source_page' => 'synthetic',
                            'spouse' => [
                                'full_name' => 'Demo External Second Spouse',
                                'gender' => 'female',
                                'source_page' => 'synthetic',
                            ],
                            'children' => [],
                        ],
                    ],
                ],
            ],
        ];
    }
}
