<?php

namespace Tests\Feature;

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

        $this->assertDatabaseCount('users', 5);
        $this->assertDatabaseCount('marriages', 2);
        $this->assertDatabaseCount('parent_child_relations', 2);

        $root = User::where('legacy_family_tree_id', 'NIT-SYNTHETIC-ROOT')->firstOrFail();
        $child = User::where('legacy_family_tree_id', 'NIT-SYNTHETIC-CHILD')->firstOrFail();
        $grandchild = User::where('legacy_family_tree_id', 'NIT-SYNTHETIC-GRANDCHILD')->firstOrFail();

        $this->assertSame('7', $root->family_tree_id);
        $this->assertSame(1, $root->level);
        $this->assertSame('7.1', $child->family_tree_id);
        $this->assertSame(2, $child->level);
        $this->assertSame($root->user_id, $child->parent_id);
        $this->assertSame('7.1.1.1', $grandchild->family_tree_id);
        $this->assertSame(3, $grandchild->level);
        $this->assertSame($child->user_id, $grandchild->parent_id);

        $rootMarriage = Marriage::where('member_id', $root->user_id)->firstOrFail();
        $childMarriage = Marriage::where('member_id', $child->user_id)->firstOrFail();
        $this->assertSame('7.0.1', $rootMarriage->spouse->family_tree_id);
        $this->assertSame('7.1.0.1', $childMarriage->spouse->family_tree_id);
        $this->assertSame($rootMarriage->marriage_id, $child->parent_marriage_id);
        $this->assertSame($childMarriage->marriage_id, $grandchild->parent_marriage_id);

        $this->assertDatabaseHas('parent_child_relations', [
            'parent_id' => $root->user_id,
            'child_id' => $child->user_id,
            'marriage_id' => $rootMarriage->marriage_id,
            'child_order' => 1,
        ]);

        config(['family_tree.login_password' => 'synthetic-login-password']);
        $this->postJson('/api/users/login', [
            'nit' => 'NIT-SYNTHETIC-CHILD',
            'password' => 'synthetic-login-password',
        ])
            ->assertOk()
            ->assertJsonPath('data.authenticated_member.user_id', $child->user_id);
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

    private function syntheticDataset(): array
    {
        return [
            'schema_version' => 1,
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
}
