<?php

namespace Tests\Feature;

use App\Models\Marriage;
use App\Models\User;
use App\Services\FamilyTreeBuilder;
use App\Services\FamilyTreeDatasetImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivateFamilyDatasetLocalTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_private_dataset_covers_generation_four_and_imports_idempotently(): void
    {
        $path = base_path('private-data/data-keseluruhan.json');
        if (! is_file($path)) {
            $this->markTestSkipped('Payload private tidak tersedia pada checkout ini.');
        }

        $dataset = json_decode(
            file_get_contents($path),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertSame(3, $dataset['schema_version'] ?? null);
        $this->assertCount(6, $dataset['roots'] ?? []);
        $this->assertSame(
            ['1', '2', '3', '4', '5', '6'],
            array_column($dataset['roots'], 'nit')
        );

        $stats = [
            'core_people' => 0,
            'aliases' => 0,
            'marriages' => 0,
            'inline_spouses' => 0,
            'relations' => 0,
            'max_nit_depth' => 0,
            'non_null_genders' => 0,
            'non_null_roles' => 0,
        ];
        $sourceNits = [];

        $walk = function (array $person) use (&$walk, &$stats, &$sourceNits): void {
            $stats['core_people']++;
            $nit = $person['nit'];
            $sourceNits[] = $nit;
            $this->assertArrayHasKey('gender', $person);
            $stats['non_null_genders'] += $person['gender'] === null ? 0 : 1;
            $stats['max_nit_depth'] = max(
                $stats['max_nit_depth'],
                count(explode('.', $nit))
            );

            foreach ($person['nit_aliases'] ?? [] as $alias) {
                $stats['aliases']++;
                $sourceNits[] = $alias['nit'];
                $stats['max_nit_depth'] = max(
                    $stats['max_nit_depth'],
                    count(explode('.', $alias['nit']))
                );
            }

            foreach ($person['marriages'] ?? [] as $marriage) {
                $stats['marriages']++;
                $this->assertArrayHasKey('member_role', $marriage);
                $this->assertArrayHasKey('spouse_role', $marriage);
                $stats['non_null_roles'] +=
                    $marriage['member_role'] === null && $marriage['spouse_role'] === null
                        ? 0
                        : 1;
                if (($marriage['spouse'] ?? null) !== null) {
                    $stats['inline_spouses']++;
                    $this->assertArrayHasKey('gender', $marriage['spouse']);
                    $stats['non_null_genders'] += $marriage['spouse']['gender'] === null ? 0 : 1;
                }
                if (array_key_exists('spouse_nit', $marriage)) {
                    $this->assertNotEmpty($marriage['spouse_nit']);
                }

                foreach ($marriage['children'] ?? [] as $child) {
                    $stats['relations']++;
                    $this->assertTrue((bool) ($child['is_biological'] ?? false));
                    $walk($child);
                }
            }

            foreach ($person['adopted_children'] ?? [] as $child) {
                $stats['relations']++;
                $this->assertFalse((bool) ($child['is_biological'] ?? true));
                $walk($child);
            }
        };

        foreach ($dataset['roots'] as $root) {
            $walk($root);
        }

        $this->assertSame(220, count($sourceNits));
        $this->assertSame(220, count(array_unique($sourceNits)));
        $this->assertSame(3, $stats['max_nit_depth']);
        $this->assertSame(216, $stats['core_people']);
        $this->assertSame(4, $stats['aliases']);
        $this->assertSame(203, $stats['marriages']);
        $this->assertSame(199, $stats['inline_spouses']);
        $this->assertSame(210, $stats['relations']);
        $this->assertSame(0, $stats['non_null_genders']);
        $this->assertSame(0, $stats['non_null_roles']);

        $importer = app(FamilyTreeDatasetImporter::class);
        $first = $importer->import($dataset);
        $second = $importer->import($dataset);

        $this->assertSame($stats['core_people'] + $stats['inline_spouses'], $first['stats']['users_created']);
        $this->assertSame($stats['marriages'], $first['stats']['marriages_created']);
        $this->assertSame($stats['relations'], $first['stats']['relations_created']);
        $this->assertSame($stats['aliases'], $first['stats']['aliases_created']);
        $this->assertSame(0, $second['stats']['users_created']);
        $this->assertSame(0, $second['stats']['marriages_created']);
        $this->assertSame(0, $second['stats']['relations_created']);
        $this->assertSame(0, $second['stats']['aliases_created']);

        $this->assertDatabaseCount('users', $stats['core_people'] + $stats['inline_spouses']);
        $this->assertDatabaseCount('marriages', $stats['marriages']);
        $this->assertDatabaseCount('parent_child_relations', $stats['relations']);
        $this->assertDatabaseCount('family_nit_aliases', $stats['aliases']);
        $this->assertSame(0, User::whereNotNull('gender')->count());
        $this->assertSame(0, Marriage::whereNotNull('member_role')->count());
        $this->assertSame(0, Marriage::whereNotNull('spouse_role')->count());

        $roots = User::query()
            ->where('is_family_member', true)
            ->whereDoesntHave('parentChildRelation')
            ->orderBy('family_tree_id')
            ->get();
        $this->assertCount(6, $roots);

        $builder = app(FamilyTreeBuilder::class);
        foreach ($roots as $root) {
            $tree = $builder->build($root);
            $this->assertSame($root->user_id, $tree['user_id']);
            $this->assertIsArray($tree['marriages']);
        }
    }
}
