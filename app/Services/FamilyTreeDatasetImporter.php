<?php

namespace App\Services;

use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class FamilyTreeDatasetImporter
{
    private const VERIFICATION_STATUSES = ['unverified', 'needs_review', 'verified'];

    private array $stats = [];

    public function __construct(
        private readonly FamilyTreeIdService $ids,
        private readonly FamilyTreeRepairService $repair
    ) {}

    public function import(array $dataset): array
    {
        $this->validateDataset($dataset);

        return DB::transaction(function () use ($dataset) {
            $this->stats = [
                'users_created' => 0,
                'users_updated' => 0,
                'marriages_created' => 0,
                'marriages_updated' => 0,
                'relations_created' => 0,
                'relations_updated' => 0,
            ];

            $source = trim($dataset['source']);
            $defaultStatus = $dataset['verification_status'] ?? 'needs_review';
            $roots = $dataset['roots'];

            usort(
                $roots,
                fn (array $left, array $right) => strnatcasecmp(
                    $left['family_tree_id'],
                    $right['family_tree_id']
                )
            );

            foreach ($roots as $index => $rootData) {
                $this->importRoot(
                    $rootData,
                    $source,
                    $defaultStatus,
                    "roots[{$index}]"
                );
            }

            $repairReport = $this->repair->analyze();
            if ($repairReport['errors'] !== []) {
                throw new RuntimeException(
                    'Family tree repair menolak dataset privat: '.implode(' ', $repairReport['errors'])
                );
            }

            $pendingRepairs = array_filter([
                'renumbered_relations' => $repairReport['stats']['renumbered_relations'],
                'id_changes' => $repairReport['stats']['id_changes'],
                'level_changes' => $repairReport['stats']['level_changes'],
                'legacy_cache_changes' => $repairReport['stats']['legacy_cache_changes'],
            ]);
            if ($pendingRepairs !== []) {
                throw new RuntimeException(
                    'Dataset privat atau graph database masih memerlukan repair: '.
                    implode(', ', array_keys($pendingRepairs)).'.'
                );
            }

            return [
                'stats' => $this->stats,
                'repair' => $repairReport['stats'],
            ];
        });
    }

    private function importRoot(
        array $data,
        string $source,
        string $defaultStatus,
        string $path
    ): void {
        $familyTreeId = trim($data['family_tree_id']);
        $root = $this->upsertFamilyMember(
            $data,
            $source,
            $defaultStatus,
            [
                'family_tree_id' => $familyTreeId,
                'level' => 1,
                'parent_id' => null,
                'parent_marriage_id' => null,
                'child_order' => null,
            ],
            $path
        );

        if (ParentChildRelation::where('child_id', $root->user_id)->exists()) {
            throw new RuntimeException("{$path} sudah terhubung sebagai child dan tidak dapat menjadi root.");
        }

        $this->importMarriages(
            $root,
            $data['marriages'] ?? [],
            $source,
            $defaultStatus,
            $path
        );
    }

    private function importMarriages(
        User $member,
        array $marriages,
        string $source,
        string $defaultStatus,
        string $memberPath
    ): void {
        usort(
            $marriages,
            fn (array $left, array $right) => $left['marriage_order'] <=> $right['marriage_order']
        );

        foreach ($marriages as $index => $marriageData) {
            $path = "{$memberPath}.marriages[{$index}]";
            $marriage = $this->upsertMarriage(
                $member,
                $marriageData,
                $source,
                $defaultStatus,
                $path
            );

            $children = $marriageData['children'] ?? [];
            usort(
                $children,
                fn (array $left, array $right) => $left['child_order'] <=> $right['child_order']
            );

            foreach ($children as $childIndex => $childData) {
                $this->importChild(
                    $member,
                    $marriage,
                    $childData,
                    $source,
                    $defaultStatus,
                    "{$path}.children[{$childIndex}]"
                );
            }
        }
    }

    private function upsertMarriage(
        User $member,
        array $data,
        string $source,
        string $defaultStatus,
        string $path
    ): Marriage {
        $order = $data['marriage_order'];
        $marriage = Marriage::query()
            ->where('member_id', $member->user_id)
            ->where('marriage_order', $order)
            ->lockForUpdate()
            ->first();
        $spouseData = $data['spouse'] ?? null;
        $spouse = null;

        if ($marriage) {
            $this->assertManagedSource($marriage->source, $source, $path);

            if ($spouseData === null && $marriage->spouse_id !== null) {
                throw new RuntimeException("{$path} mendeklarasikan pasangan tidak diketahui, tetapi marriage sudah mempunyai spouse.");
            }

            if ($spouseData !== null) {
                $spouse = $marriage->spouse_id === null
                    ? $this->createSpouse($member, $order, $spouseData, $source, $defaultStatus, $path)
                    : User::query()->lockForUpdate()->findOrFail($marriage->spouse_id);

                if ($marriage->spouse_id !== null) {
                    $this->updateSpouse(
                        $spouse,
                        $member,
                        $order,
                        $spouseData,
                        $source,
                        $defaultStatus,
                        $path
                    );
                }
            }
        } elseif ($spouseData !== null) {
            $spouse = $this->createSpouse(
                $member,
                $order,
                $spouseData,
                $source,
                $defaultStatus,
                $path
            );
        }

        $attributes = [
            'member_id' => $member->user_id,
            'spouse_id' => $spouse?->user_id,
            'marriage_order' => $order,
            'source_page' => $this->nullableString($data['source_page'] ?? null),
            'source' => $source,
            'verification_status' => $data['verification_status'] ?? $defaultStatus,
        ];

        if (! $marriage) {
            $marriage = Marriage::create($attributes);
            $this->stats['marriages_created']++;
        } else {
            $marriage->fill($attributes);
            if ($marriage->isDirty()) {
                $marriage->save();
                $this->stats['marriages_updated']++;
            }
        }

        return $marriage;
    }

    private function createSpouse(
        User $member,
        int $marriageOrder,
        array $data,
        string $source,
        string $defaultStatus,
        string $path
    ): User {
        $familyTreeId = $this->ids->spouseId($member, $marriageOrder);
        $this->assertFamilyTreeIdAvailable($familyTreeId, null, $path);

        $spouse = User::create(array_merge(
            $this->personFacts($data, $source, $defaultStatus),
            [
                'family_tree_id' => $familyTreeId,
                'legacy_family_tree_id' => null,
                'level' => $member->level,
                'is_family_member' => false,
                'parent_id' => null,
                'parent_marriage_id' => null,
                'child_order' => null,
            ]
        ));
        $this->stats['users_created']++;

        return $spouse;
    }

    private function updateSpouse(
        User $spouse,
        User $member,
        int $marriageOrder,
        array $data,
        string $source,
        string $defaultStatus,
        string $path
    ): void {
        $this->assertManagedSource($spouse->source, $source, "{$path}.spouse");
        if ($spouse->is_family_member || $spouse->legacy_family_tree_id !== null) {
            throw new RuntimeException("{$path}.spouse bukan record pasangan eksternal yang aman diperbarui.");
        }

        $familyTreeId = $this->ids->spouseId($member, $marriageOrder);
        $this->assertFamilyTreeIdAvailable($familyTreeId, $spouse->user_id, "{$path}.spouse");
        $spouse->fill(array_merge(
            $this->personFacts($data, $source, $defaultStatus),
            [
                'family_tree_id' => $familyTreeId,
                'level' => $member->level,
                'is_family_member' => false,
                'parent_id' => null,
                'parent_marriage_id' => null,
                'child_order' => null,
            ]
        ));

        if ($spouse->isDirty()) {
            $spouse->save();
            $this->stats['users_updated']++;
        }
    }

    private function importChild(
        User $parent,
        Marriage $marriage,
        array $data,
        string $source,
        string $defaultStatus,
        string $path
    ): void {
        $childOrder = $data['child_order'];
        $familyTreeId = $this->ids->childId(
            $parent,
            $marriage->marriage_order,
            $childOrder
        );
        $child = $this->upsertFamilyMember(
            $data,
            $source,
            $defaultStatus,
            [
                'family_tree_id' => $familyTreeId,
                'level' => $parent->level + 1,
                'parent_id' => $parent->user_id,
                'parent_marriage_id' => $marriage->marriage_id,
                'child_order' => $childOrder,
            ],
            $path
        );

        $relation = ParentChildRelation::query()
            ->where('child_id', $child->user_id)
            ->lockForUpdate()
            ->first();

        if ($relation) {
            if (
                $relation->parent_id !== $parent->user_id
                || $relation->marriage_id !== $marriage->marriage_id
                || $relation->child_order !== $childOrder
            ) {
                throw new RuntimeException("{$path} sudah mempunyai topology parent/marriage/order yang berbeda.");
            }
        } else {
            $orderOwner = ParentChildRelation::query()
                ->where('marriage_id', $marriage->marriage_id)
                ->where('child_order', $childOrder)
                ->lockForUpdate()
                ->first();
            if ($orderOwner) {
                throw new RuntimeException("{$path} bertabrakan dengan child_order yang sudah digunakan.");
            }
        }

        $attributes = [
            'parent_id' => $parent->user_id,
            'child_id' => $child->user_id,
            'marriage_id' => $marriage->marriage_id,
            'child_order' => $childOrder,
            'source_page' => $this->nullableString($data['source_page'] ?? null),
            'verification_status' => $data['verification_status'] ?? $defaultStatus,
        ];

        if (! $relation) {
            ParentChildRelation::create($attributes);
            $this->stats['relations_created']++;
        } else {
            $relation->fill($attributes);
            if ($relation->isDirty()) {
                $relation->save();
                $this->stats['relations_updated']++;
            }
        }

        $this->importMarriages(
            $child,
            $data['marriages'] ?? [],
            $source,
            $defaultStatus,
            $path
        );
    }

    private function upsertFamilyMember(
        array $data,
        string $source,
        string $defaultStatus,
        array $structure,
        string $path
    ): User {
        $nit = trim($data['nit']);
        $user = User::query()
            ->where('legacy_family_tree_id', $nit)
            ->lockForUpdate()
            ->first();

        $this->assertFamilyTreeIdAvailable(
            $structure['family_tree_id'],
            $user?->user_id,
            $path
        );

        $attributes = array_merge(
            $this->personFacts($data, $source, $defaultStatus),
            $structure,
            [
                'legacy_family_tree_id' => $nit,
                'is_family_member' => true,
            ]
        );

        if (! $user) {
            $user = User::create($attributes);
            $this->stats['users_created']++;

            return $user;
        }

        $this->assertManagedSource($user->source, $source, $path);
        if (! $user->is_family_member) {
            throw new RuntimeException("{$path} memakai NIT milik record pasangan eksternal.");
        }

        $user->fill($attributes);
        if ($user->isDirty()) {
            $user->save();
            $this->stats['users_updated']++;
        }

        return $user;
    }

    private function personFacts(
        array $data,
        string $source,
        string $defaultStatus
    ): array {
        return [
            'full_name' => trim($data['full_name']),
            'address' => $this->nullableString($data['address'] ?? null),
            'birth_year' => isset($data['birth_year']) ? (string) $data['birth_year'] : null,
            'source_page' => $this->nullableString($data['source_page'] ?? null),
            'source_notes' => $this->nullableString($data['source_notes'] ?? null),
            'source' => $source,
            'verification_status' => $data['verification_status'] ?? $defaultStatus,
        ];
    }

    private function assertFamilyTreeIdAvailable(
        string $familyTreeId,
        ?int $exceptUserId,
        string $path
    ): void {
        $query = User::where('family_tree_id', $familyTreeId);
        if ($exceptUserId !== null) {
            $query->where('user_id', '!=', $exceptUserId);
        }

        if ($query->exists()) {
            throw new RuntimeException("{$path} menghasilkan family_tree_id yang sudah digunakan.");
        }
    }

    private function assertManagedSource($currentSource, string $source, string $path): void
    {
        if (trim((string) $currentSource) !== $source) {
            throw new RuntimeException("{$path} bertabrakan dengan record dari source lain.");
        }
    }

    private function validateDataset(array $dataset): void
    {
        $this->assertAllowedKeys(
            $dataset,
            ['schema_version', 'source', 'verification_status', 'roots'],
            'dataset'
        );

        if (($dataset['schema_version'] ?? null) !== 1) {
            throw new InvalidArgumentException('dataset.schema_version harus bernilai integer 1.');
        }

        $this->assertRequiredString($dataset, 'source', 'dataset');
        if (in_array(strtolower(trim($dataset['source'])), ['test', 'testing', 'dummy'], true)) {
            throw new InvalidArgumentException('dataset.source tidak boleh memakai marker testing.');
        }

        $this->assertVerificationStatus(
            $dataset['verification_status'] ?? 'needs_review',
            'dataset.verification_status'
        );

        if (! isset($dataset['roots']) || ! is_array($dataset['roots']) || ! array_is_list($dataset['roots']) || $dataset['roots'] === []) {
            throw new InvalidArgumentException('dataset.roots harus berupa list yang tidak kosong.');
        }

        $seenNits = [];
        $seenRootIds = [];
        foreach ($dataset['roots'] as $index => $root) {
            if (! is_array($root)) {
                throw new InvalidArgumentException("roots[{$index}] harus berupa object.");
            }

            $this->validatePerson($root, "roots[{$index}]", true, $seenNits);
            $rootId = $root['family_tree_id'];
            if (isset($seenRootIds[$rootId])) {
                throw new InvalidArgumentException("roots[{$index}].family_tree_id duplikat.");
            }
            $seenRootIds[$rootId] = true;
        }
    }

    private function validatePerson(
        array $person,
        string $path,
        bool $isRoot,
        array &$seenNits
    ): void {
        $allowed = [
            'nit',
            'full_name',
            'address',
            'birth_year',
            'source_page',
            'source_notes',
            'verification_status',
            'marriages',
        ];
        $allowed[] = $isRoot ? 'family_tree_id' : 'child_order';
        $this->assertAllowedKeys($person, $allowed, $path);

        $this->assertRequiredString($person, 'nit', $path);
        $this->assertRequiredString($person, 'full_name', $path);
        $nit = trim($person['nit']);
        if (isset($seenNits[$nit])) {
            throw new InvalidArgumentException("{$path}.nit duplikat dalam payload.");
        }
        $seenNits[$nit] = true;

        if ($isRoot) {
            $this->assertRequiredString($person, 'family_tree_id', $path);
            if (preg_match('/^\d+$/', $person['family_tree_id']) !== 1) {
                throw new InvalidArgumentException("{$path}.family_tree_id harus berupa root angka tanpa titik.");
            }
        } else {
            $this->assertPositiveInteger($person['child_order'] ?? null, "{$path}.child_order");
        }

        $this->validateOptionalPersonFields($person, $path);
        $marriages = $person['marriages'] ?? [];
        if (! is_array($marriages) || ! array_is_list($marriages)) {
            throw new InvalidArgumentException("{$path}.marriages harus berupa list.");
        }

        $orders = [];
        foreach ($marriages as $index => $marriage) {
            if (! is_array($marriage)) {
                throw new InvalidArgumentException("{$path}.marriages[{$index}] harus berupa object.");
            }
            $this->validateMarriage($marriage, "{$path}.marriages[{$index}]", $seenNits);
            $order = $marriage['marriage_order'];
            if (isset($orders[$order])) {
                throw new InvalidArgumentException("{$path}.marriages mempunyai marriage_order duplikat.");
            }
            $orders[$order] = true;
        }
    }

    private function validateMarriage(array $marriage, string $path, array &$seenNits): void
    {
        $this->assertAllowedKeys(
            $marriage,
            ['marriage_order', 'source_page', 'verification_status', 'spouse', 'children'],
            $path
        );
        $this->assertPositiveInteger($marriage['marriage_order'] ?? null, "{$path}.marriage_order");
        $this->assertOptionalString($marriage, 'source_page', $path, 255);
        if (array_key_exists('verification_status', $marriage)) {
            $this->assertVerificationStatus($marriage['verification_status'], "{$path}.verification_status");
        }

        $spouse = $marriage['spouse'] ?? null;
        if ($spouse !== null) {
            if (! is_array($spouse)) {
                throw new InvalidArgumentException("{$path}.spouse harus berupa object atau null.");
            }
            $this->assertAllowedKeys(
                $spouse,
                ['full_name', 'address', 'birth_year', 'source_page', 'source_notes', 'verification_status'],
                "{$path}.spouse"
            );
            $this->assertRequiredString($spouse, 'full_name', "{$path}.spouse");
            $this->validateOptionalPersonFields($spouse, "{$path}.spouse");
        }

        $children = $marriage['children'] ?? [];
        if (! is_array($children) || ! array_is_list($children)) {
            throw new InvalidArgumentException("{$path}.children harus berupa list.");
        }

        $orders = [];
        foreach ($children as $index => $child) {
            if (! is_array($child)) {
                throw new InvalidArgumentException("{$path}.children[{$index}] harus berupa object.");
            }
            $this->validatePerson($child, "{$path}.children[{$index}]", false, $seenNits);
            $order = $child['child_order'];
            if (isset($orders[$order])) {
                throw new InvalidArgumentException("{$path}.children mempunyai child_order duplikat.");
            }
            $orders[$order] = true;
        }
    }

    private function validateOptionalPersonFields(array $data, string $path): void
    {
        $this->assertOptionalString($data, 'address', $path, 255);
        $this->assertOptionalString($data, 'source_page', $path, 255);
        $this->assertOptionalString($data, 'source_notes', $path, null);

        if (isset($data['birth_year']) && preg_match('/^\d{4}$/', (string) $data['birth_year']) !== 1) {
            throw new InvalidArgumentException("{$path}.birth_year harus null atau empat digit.");
        }
        if (array_key_exists('verification_status', $data)) {
            $this->assertVerificationStatus($data['verification_status'], "{$path}.verification_status");
        }
    }

    private function assertRequiredString(array $data, string $key, string $path): void
    {
        if (! isset($data[$key]) || ! is_string($data[$key]) || trim($data[$key]) === '') {
            throw new InvalidArgumentException("{$path}.{$key} wajib berupa string yang tidak kosong.");
        }
        if (strlen(trim($data[$key])) > 255) {
            throw new InvalidArgumentException("{$path}.{$key} melewati 255 karakter.");
        }
    }

    private function assertOptionalString(
        array $data,
        string $key,
        string $path,
        ?int $maxLength
    ): void {
        if (! array_key_exists($key, $data) || $data[$key] === null) {
            return;
        }
        if (! is_string($data[$key])) {
            throw new InvalidArgumentException("{$path}.{$key} harus berupa string atau null.");
        }
        if ($maxLength !== null && strlen($data[$key]) > $maxLength) {
            throw new InvalidArgumentException("{$path}.{$key} melewati {$maxLength} karakter.");
        }
    }

    private function assertPositiveInteger($value, string $path): void
    {
        if (! is_int($value) || $value < 1 || $value > 65535) {
            throw new InvalidArgumentException("{$path} harus berupa integer positif.");
        }
    }

    private function assertVerificationStatus($status, string $path): void
    {
        if (! is_string($status) || ! in_array($status, self::VERIFICATION_STATUSES, true)) {
            throw new InvalidArgumentException(
                "{$path} harus salah satu: ".implode(', ', self::VERIFICATION_STATUSES).'.'
            );
        }
    }

    private function assertAllowedKeys(array $data, array $allowed, string $path): void
    {
        $unknown = array_values(array_diff(array_keys($data), $allowed));
        if ($unknown !== []) {
            throw new InvalidArgumentException(
                "{$path} mempunyai field yang tidak didukung: ".implode(', ', $unknown).'.'
            );
        }
    }

    private function nullableString($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
