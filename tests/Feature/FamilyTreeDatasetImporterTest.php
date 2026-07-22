<?php

namespace Tests\Feature;

use App\Models\FamilyNitAlias;
use App\Models\Marriage;
use App\Models\User;
use App\Services\FamilyTreeDatasetImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class FamilyTreeDatasetImporterTest extends TestCase
{
    use RefreshDatabase;

    public function test_tracked_schema_three_example_imports_successfully(): void
    {
        $dataset = json_decode(
            file_get_contents(base_path('database/seeders/examples/private-family-tree.example.json')),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $result = app(FamilyTreeDatasetImporter::class)->import($dataset);

        $this->assertSame(7, $result['stats']['users_created']);
        $this->assertSame(3, $result['stats']['marriages_created']);
        $this->assertSame(1, $result['stats']['marriages_updated']);
        $this->assertSame(3, $result['stats']['relations_created']);
        $this->assertSame(1, $result['stats']['aliases_created']);
        $this->assertDatabaseCount('users', 7);
        $this->assertDatabaseCount('marriages', 3);
        $this->assertDatabaseCount('parent_child_relations', 3);
        $this->assertDatabaseCount('family_nit_aliases', 1);

        $firstChild = User::where('legacy_family_tree_id', 'NIT-SYNTHETIC-CHILD')->firstOrFail();
        $secondChild = User::where('legacy_family_tree_id', 'NIT-SYNTHETIC-SECOND-CHILD')->firstOrFail();

        $this->assertDatabaseHas('marriages', [
            'member_id' => $firstChild->user_id,
            'spouse_id' => $secondChild->user_id,
            'member_role' => 'husband',
            'spouse_role' => 'wife',
            'verification_status' => 'verified',
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $firstChild->user_id,
            'gender' => 'male',
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $secondChild->user_id,
            'gender' => 'female',
        ]);
    }

    public function test_it_imports_nested_dataset_idempotently_and_seeded_nit_can_login(): void
    {
        $importer = app(FamilyTreeDatasetImporter::class);

        $first = $importer->import($this->syntheticDataset());
        $second = $importer->import($this->syntheticDataset());

        $this->assertSame(5, $first['stats']['users_created']);
        $this->assertSame(2, $first['stats']['marriages_created']);
        $this->assertSame(2, $first['stats']['relations_created']);
        $this->assertSame(0, $second['stats']['users_created']);
        $this->assertSame(0, $second['stats']['marriages_created']);
        $this->assertSame(0, $second['stats']['relations_created']);
        $this->assertSame([], $first['warnings']);

        $this->assertDatabaseCount('users', 5);
        $this->assertDatabaseCount('marriages', 2);
        $this->assertDatabaseCount('parent_child_relations', 2);

        $root = User::where('legacy_family_tree_id', 'NIT-SYNTHETIC-ROOT')->firstOrFail();
        $child = User::where('legacy_family_tree_id', 'NIT-SYNTHETIC-CHILD')->firstOrFail();
        $grandchild = User::where('legacy_family_tree_id', 'NIT-SYNTHETIC-GRANDCHILD')->firstOrFail();

        $this->assertSame('7', $root->family_tree_id);
        $this->assertSame(1, $root->level);
        $this->assertSame('7.1.1', $child->family_tree_id);
        $this->assertSame(2, $child->level);
        $this->assertSame($root->user_id, $child->parent_id);
        $this->assertSame('7.1.1.1.1', $grandchild->family_tree_id);
        $this->assertSame(3, $grandchild->level);
        $this->assertSame($child->user_id, $grandchild->parent_id);

        $rootMarriage = Marriage::where('member_id', $root->user_id)->firstOrFail();
        $childMarriage = Marriage::where('member_id', $child->user_id)->firstOrFail();
        $this->assertSame('7.0.1', $rootMarriage->spouse->family_tree_id);
        $this->assertSame('7.1.1.0.1', $childMarriage->spouse->family_tree_id);
        $this->assertSame($rootMarriage->marriage_id, $child->parent_marriage_id);
        $this->assertSame($childMarriage->marriage_id, $grandchild->parent_marriage_id);
        $this->assertNull($root->getRawOriginal('gender'));
        $this->assertNull($rootMarriage->getRawOriginal('member_role'));
        $this->assertNull($rootMarriage->getRawOriginal('spouse_role'));
        $this->assertNull($rootMarriage->spouse->getRawOriginal('gender'));

        $this->assertDatabaseHas('parent_child_relations', [
            'parent_id' => $root->user_id,
            'child_id' => $child->user_id,
            'marriage_id' => $rootMarriage->marriage_id,
            'child_order' => 1,
            'relationship_type' => 'biological',
            'lineage_order' => 1,
        ]);

        config(['family_tree.login_password' => 'synthetic-login-password']);
        $this->postJson('/api/users/login', [
            'nit' => 'NIT-SYNTHETIC-CHILD',
            'password' => 'synthetic-login-password',
        ])
            ->assertOk()
            ->assertJsonPath('data.authenticated_member.user_id', $child->user_id);
    }

    public function test_schema_two_imports_gender_and_complementary_roles_in_both_directions(): void
    {
        $dataset = $this->syntheticDataset();
        $dataset['roots'][0]['gender'] = 'female';
        $dataset['roots'][0]['marriages'][0]['member_role'] = 'wife';
        $dataset['roots'][0]['marriages'][0]['spouse_role'] = 'husband';
        $dataset['roots'][0]['marriages'][0]['spouse']['gender'] = 'male';

        $child = &$dataset['roots'][0]['marriages'][0]['children'][0];
        $child['gender'] = null;
        $child['marriages'][0]['member_role'] = 'husband';
        $child['marriages'][0]['spouse_role'] = 'wife';
        $child['marriages'][0]['spouse']['gender'] = null;
        $child['marriages'][0]['children'][0]['gender'] = 'female';
        unset($child);

        app(FamilyTreeDatasetImporter::class)->import($dataset);

        $root = User::where('legacy_family_tree_id', 'NIT-SYNTHETIC-ROOT')->firstOrFail();
        $child = User::where('legacy_family_tree_id', 'NIT-SYNTHETIC-CHILD')->firstOrFail();
        $grandchild = User::where('legacy_family_tree_id', 'NIT-SYNTHETIC-GRANDCHILD')->firstOrFail();
        $rootMarriage = Marriage::where('member_id', $root->user_id)->firstOrFail();
        $childMarriage = Marriage::where('member_id', $child->user_id)->firstOrFail();

        $this->assertDatabaseHas('users', ['user_id' => $root->user_id, 'gender' => 'female']);
        $this->assertDatabaseHas('users', [
            'user_id' => $rootMarriage->spouse_id,
            'gender' => 'male',
        ]);
        $this->assertNull($child->getRawOriginal('gender'));
        $this->assertDatabaseHas('users', [
            'user_id' => $grandchild->user_id,
            'gender' => 'female',
        ]);
        $this->assertNull($childMarriage->spouse->getRawOriginal('gender'));
        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $rootMarriage->marriage_id,
            'member_role' => 'wife',
            'spouse_role' => 'husband',
        ]);
        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $childMarriage->marriage_id,
            'member_role' => 'husband',
            'spouse_role' => 'wife',
        ]);
    }

    public function test_invalid_person_and_spouse_gender_are_rejected_before_any_write(): void
    {
        $invalidDatasets = [];
        $invalidRoot = $this->syntheticDataset();
        $invalidRoot['roots'][0]['gender'] = 'unknown';
        $invalidDatasets[] = $invalidRoot;

        $invalidSpouse = $this->syntheticDataset();
        $invalidSpouse['roots'][0]['marriages'][0]['spouse']['gender'] = 'unknown';
        $invalidDatasets[] = $invalidSpouse;

        foreach ($invalidDatasets as $dataset) {
            try {
                app(FamilyTreeDatasetImporter::class)->import($dataset);
                $this->fail('Importer seharusnya menolak gender di luar male, female, atau null.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('gender harus salah satu', $exception->getMessage());
            }
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('marriages', 0);
    }

    public function test_marriage_roles_must_be_complementary_or_both_null(): void
    {
        foreach ([
            ['husband', 'husband'],
            ['husband', null],
            [null, 'wife'],
        ] as [$memberRole, $spouseRole]) {
            $dataset = $this->syntheticDataset();
            $dataset['roots'][0]['marriages'][0]['member_role'] = $memberRole;
            $dataset['roots'][0]['marriages'][0]['spouse_role'] = $spouseRole;

            try {
                app(FamilyTreeDatasetImporter::class)->import($dataset);
                $this->fail('Importer seharusnya menolak pasangan marriage role yang tidak valid.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('saling melengkapi atau keduanya null', $exception->getMessage());
            }
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('marriages', 0);
    }

    public function test_invalid_duplicate_nit_is_rejected_before_any_write(): void
    {
        $dataset = $this->syntheticDataset();
        $dataset['roots'][0]['marriages'][0]['children'][0]['marriages'][0]['children'][0]['nit'] =
            'NIT-SYNTHETIC-CHILD';

        try {
            app(FamilyTreeDatasetImporter::class)->import($dataset);
            $this->fail('Importer seharusnya menolak NIT duplikat.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('users', 0);
            $this->assertDatabaseCount('marriages', 0);
            $this->assertDatabaseCount('parent_child_relations', 0);
        }
    }

    public function test_it_refuses_to_repair_an_unrelated_existing_graph(): void
    {
        $existing = User::factory()->create([
            'family_tree_id' => '8',
            'legacy_family_tree_id' => 'NIT-EXISTING-ROOT',
            'level' => 9,
            'is_family_member' => true,
            'parent_id' => null,
            'parent_marriage_id' => null,
            'child_order' => null,
            'source' => 'user_input',
            'verification_status' => 'unverified',
        ]);

        try {
            app(FamilyTreeDatasetImporter::class)->import($this->syntheticDataset());
            $this->fail('Importer seharusnya tidak memperbaiki graph lain secara otomatis.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('memerlukan repair', $exception->getMessage());
        }

        $this->assertSame(9, $existing->fresh()->level);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseMissing('users', [
            'legacy_family_tree_id' => 'NIT-SYNTHETIC-ROOT',
        ]);
    }

    public function test_schema_two_rejects_lineage_order_that_conflicts_with_source_nit(): void
    {
        $dataset = [
            'schema_version' => 2,
            'source' => 'pdf_fixture',
            'verification_status' => 'needs_review',
            'roots' => [[
                'family_tree_id' => '1',
                'nit' => '1',
                'full_name' => 'Root',
                'marriages' => [],
                'adopted_children' => [[
                    'relationship_type' => 'adopted',
                    'lineage_order' => 2,
                    'nit' => '1.1',
                    'full_name' => 'Conflicting Child',
                    'marriages' => [],
                    'adopted_children' => [],
                ]],
            ]],
        ];

        try {
            app(FamilyTreeDatasetImporter::class)->import($dataset);
            $this->fail('Importer seharusnya menolak lineage_order yang bertentangan dengan NIT sumber.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('suffix NIT sumber', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('parent_child_relations', 0);
    }

    public function test_schema_one_is_rejected_instead_of_guessing_relationship_types(): void
    {
        $dataset = $this->syntheticDataset();
        $dataset['schema_version'] = 1;

        try {
            app(FamilyTreeDatasetImporter::class)->import($dataset);
            $this->fail('Importer seharusnya menolak schema v1 yang tidak eksplisit.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('integer 2', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('marriages', 0);
        $this->assertDatabaseCount('parent_child_relations', 0);
    }

    public function test_schema_three_imports_aliases_and_resolves_a_forward_internal_spouse_reference(): void
    {
        $importer = app(FamilyTreeDatasetImporter::class);
        $dataset = $this->aliasAwareDataset();

        $first = $importer->import($dataset);
        $second = $importer->import($dataset);

        $firstMember = User::where('legacy_family_tree_id', '1.1')->firstOrFail();
        $secondMember = User::where('legacy_family_tree_id', '2.1')->firstOrFail();
        $internalMarriage = Marriage::query()
            ->where('member_id', $firstMember->user_id)
            ->where('marriage_order', 1)
            ->firstOrFail();

        $this->assertSame($secondMember->user_id, $internalMarriage->spouse_id);
        $this->assertSame(1, $first['stats']['aliases_created']);
        $this->assertSame(0, $second['stats']['aliases_created']);
        $this->assertSame(0, $second['stats']['aliases_updated']);
        $this->assertDatabaseHas('family_nit_aliases', [
            'user_id' => $secondMember->user_id,
            'nit' => '3.3.4',
            'source_page' => 'fixture-alias',
            'verification_status' => 'verified',
        ]);
        $this->assertSame(
            $secondMember->user_id,
            FamilyNitAlias::where('nit', '3.3.4')->firstOrFail()->user->user_id
        );
    }

    public function test_schema_three_rejects_inline_spouse_and_spouse_nit_together_before_writing(): void
    {
        $dataset = $this->aliasAwareDataset();
        $dataset['roots'][0]['marriages'][0]['children'][0]['marriages'][0]['spouse'] = [
            'full_name' => 'Conflicting External Spouse',
        ];

        try {
            app(FamilyTreeDatasetImporter::class)->import($dataset);
            $this->fail('Importer seharusnya menolak dua bentuk spouse sekaligus.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('tidak boleh dikirim bersamaan', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('family_nit_aliases', 0);
        $this->assertDatabaseCount('marriages', 0);
    }

    public function test_schema_three_rolls_back_when_spouse_nit_cannot_be_resolved(): void
    {
        $dataset = $this->aliasAwareDataset();
        $dataset['roots'][0]['marriages'][0]['children'][0]['marriages'][0]['spouse_nit'] =
            'NIT-NOT-IN-DATASET';

        try {
            app(FamilyTreeDatasetImporter::class)->import($dataset);
            $this->fail('Importer seharusnya menolak spouse_nit yang tidak tersedia.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString(
                'tidak mengarah ke anggota keluarga yang tersedia',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('family_nit_aliases', 0);
        $this->assertDatabaseCount('marriages', 0);
        $this->assertDatabaseCount('parent_child_relations', 0);
    }

    private function syntheticDataset(): array
    {
        return [
            'schema_version' => 2,
            'source' => 'pdf_fixture',
            'verification_status' => 'needs_review',
            'roots' => [
                [
                    'family_tree_id' => '7',
                    'nit' => 'NIT-SYNTHETIC-ROOT',
                    'full_name' => 'Synthetic Root',
                    'source_page' => 'fixture',
                    'marriages' => [
                        [
                            'marriage_order' => 1,
                            'source_page' => 'fixture',
                            'spouse' => [
                                'full_name' => 'Synthetic Root Spouse',
                                'source_page' => 'fixture',
                            ],
                            'children' => [
                                [
                                    'relationship_type' => 'biological',
                                    'lineage_order' => 1,
                                    'child_order' => 1,
                                    'nit' => 'NIT-SYNTHETIC-CHILD',
                                    'full_name' => 'Synthetic Child',
                                    'source_page' => 'fixture',
                                    'marriages' => [
                                        [
                                            'marriage_order' => 1,
                                            'source_page' => 'fixture',
                                            'spouse' => [
                                                'full_name' => 'Synthetic Child Spouse',
                                                'source_page' => 'fixture',
                                            ],
                                            'children' => [
                                                [
                                                    'relationship_type' => 'biological',
                                                    'lineage_order' => 1,
                                                    'child_order' => 1,
                                                    'nit' => 'NIT-SYNTHETIC-GRANDCHILD',
                                                    'full_name' => 'Synthetic Grandchild',
                                                    'source_page' => 'fixture',
                                                    'marriages' => [],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function aliasAwareDataset(): array
    {
        return [
            'schema_version' => 3,
            'source' => 'pdf_fixture',
            'verification_status' => 'needs_review',
            'roots' => [
                [
                    'family_tree_id' => '1',
                    'nit' => '1',
                    'full_name' => 'First Root',
                    'marriages' => [[
                        'marriage_order' => 1,
                        'children' => [[
                            'relationship_type' => 'biological',
                            'lineage_order' => 1,
                            'child_order' => 1,
                            'nit' => '1.1',
                            'full_name' => 'First Internal Member',
                            'marriages' => [[
                                'marriage_order' => 1,
                                'spouse_nit' => '3.3.4',
                                'verification_status' => 'verified',
                                'children' => [],
                            ]],
                        ]],
                    ]],
                ],
                [
                    'family_tree_id' => '2',
                    'nit' => '2',
                    'full_name' => 'Second Root',
                    'marriages' => [[
                        'marriage_order' => 1,
                        'children' => [[
                            'relationship_type' => 'biological',
                            'lineage_order' => 1,
                            'child_order' => 1,
                            'nit' => '2.1',
                            'nit_aliases' => [[
                                'nit' => '3.3.4',
                                'source_page' => 'fixture-alias',
                                'source_notes' => 'Same person on another source branch.',
                                'verification_status' => 'verified',
                            ]],
                            'full_name' => 'Second Internal Member',
                            'marriages' => [],
                        ]],
                    ]],
                ],
            ],
        ];
    }
}
