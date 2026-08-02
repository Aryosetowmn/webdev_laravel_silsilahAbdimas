<?php

namespace App\Services;

use App\Enums\ParentChildRelationshipType;
use App\Models\FamilyNitAlias;
use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class FamilyTreeDatasetImporter
{
    private const VERIFICATION_STATUSES = ['unverified', 'needs_review', 'verified'];

    private const SUPPORTED_SCHEMA_VERSIONS = [2, 3];

    private const GENDERS = ['male', 'female'];

    private const MARRIAGE_ROLES = ['husband', 'wife'];

    private array $stats = [];

    private array $deferredSpouseLinks = [];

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
                'aliases_created' => 0,
                'aliases_updated' => 0,
            ];
            $this->deferredSpouseLinks = [];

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

            $this->resolveDeferredSpouseLinks();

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
                'warnings' => [],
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

        // Import the marriage-less adoption branch first. Besides making the
        // persisted history unambiguous, this exercises the important case
        // where an adopted child exists before the parent later marries.
        $this->importAdoptedChildren(
            $root,
            $data['adopted_children'] ?? [],
            $source,
            $defaultStatus,
            $path
        );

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

    private function importAdoptedChildren(
        User $parent,
        array $children,
        string $source,
        string $defaultStatus,
        string $parentPath
    ): void {
        foreach ($children as $index => $childData) {
            $this->importChild(
                $parent,
                null,
                $childData,
                $source,
                $defaultStatus,
                "{$parentPath}.adopted_children[{$index}]"
            );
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
        $spouseNit = array_key_exists('spouse_nit', $data)
            ? trim($data['spouse_nit'])
            : null;
        $spouse = null;

        if ($marriage) {
            $this->assertManagedSource($marriage->source, $source, $path);

            if ($spouseData === null && $spouseNit === null && $marriage->spouse_id !== null) {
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

        $spouseId = $spouse?->user_id;
        if ($spouseNit !== null && $marriage?->spouse_id !== null) {
            // Keep an existing internal link until the deferred pass verifies
            // that spouse_nit still resolves to the same canonical person.
            $spouseId = (int) $marriage->spouse_id;
        }

        $attributes = [
            'member_id' => $member->user_id,
            'spouse_id' => $spouseId,
            'status' => $data['status'] ?? \App\Enums\MarriageStatus::MARRIED->value,
            'marriage_order' => $order,
            'member_role' => $data['member_role'] ?? null,
            'spouse_role' => $data['spouse_role'] ?? null,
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

        if ($spouseNit !== null) {
            $this->deferredSpouseLinks[] = [
                'marriage_id' => (int) $marriage->marriage_id,
                'member_id' => (int) $member->user_id,
                'spouse_nit' => $spouseNit,
                'path' => $path,
            ];
        }

        return $marriage;
    }

    private function resolveDeferredSpouseLinks(): void
    {
        foreach ($this->deferredSpouseLinks as $link) {
            $marriage = Marriage::query()
                ->lockForUpdate()
                ->findOrFail($link['marriage_id']);
            $spouse = $this->findFamilyMemberByNit($link['spouse_nit'], true);

            if (! $spouse) {
                throw new RuntimeException(
                    "{$link['path']}.spouse_nit tidak mengarah ke anggota keluarga yang tersedia."
                );
            }

            if ((int) $spouse->user_id === $link['member_id']) {
                throw new RuntimeException(
                    "{$link['path']}.spouse_nit tidak boleh mengarah ke member yang sama."
                );
            }

            if (
                $marriage->spouse_id !== null
                && (int) $marriage->spouse_id !== (int) $spouse->user_id
            ) {
                throw new RuntimeException(
                    "{$link['path']}.spouse_nit berbeda dari spouse yang sudah terhubung."
                );
            }

            $ownedMarriage = Marriage::query()
                ->where('spouse_id', $spouse->user_id)
                ->where('marriage_id', '!=', $marriage->marriage_id)
                ->lockForUpdate()
                ->first();
            if ($ownedMarriage) {
                throw new RuntimeException(
                    "{$link['path']}.spouse_nit sudah menjadi spouse pada marriage lain."
                );
            }

            if ($marriage->spouse_id === null) {
                $marriage->spouse_id = $spouse->user_id;
                $marriage->save();
                $this->stats['marriages_updated']++;
            }
        }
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
        ?Marriage $marriage,
        array $data,
        string $source,
        string $defaultStatus,
        string $path
    ): void {
        $relationshipType = $this->normalizeRelationshipType(
            $data['relationship_type'],
            "{$path}.relationship_type"
        );
        $lineageOrder = $this->resolveLineageOrder($parent, $data, $path);
        $childOrder = $marriage === null ? null : (int) $data['child_order'];
        $familyTreeId = $marriage === null
            ? $this->ids->adoptionId($parent, $lineageOrder)
            : $this->ids->childId($parent, (int) $marriage->marriage_order, (int) $childOrder);
        $child = $this->upsertFamilyMember(
            $data,
            $source,
            $defaultStatus,
            [
                'family_tree_id' => $familyTreeId,
                'level' => $parent->level + 1,
                'parent_id' => $parent->user_id,
                'parent_marriage_id' => $marriage?->marriage_id,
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
                || $this->nullableInt($relation->marriage_id) !== $this->nullableInt($marriage?->marriage_id)
                || $relation->child_order !== $childOrder
                || $this->relationshipTypeValue($relation->relationship_type) !== $relationshipType
                || (int) $relation->lineage_order !== $lineageOrder
            ) {
                throw new RuntimeException("{$path} sudah mempunyai topology parent/marriage/type/order yang berbeda.");
            }
        } else {
            $lineageOwner = ParentChildRelation::query()
                ->where('parent_id', $parent->user_id)
                ->where('lineage_order', $lineageOrder)
                ->lockForUpdate()
                ->first();
            if ($lineageOwner) {
                throw new RuntimeException("{$path} bertabrakan dengan lineage_order yang sudah digunakan.");
            }

            $orderOwner = $marriage === null
                ? null
                : ParentChildRelation::query()
                    ->where('marriage_id', $marriage->marriage_id)
                    ->where('child_order', $childOrder)
                    ->lockForUpdate()
                    ->first();
            if ($orderOwner !== null) {
                throw new RuntimeException("{$path} bertabrakan dengan child_order yang sudah digunakan.");
            }
        }

        $attributes = [
            'parent_id' => $parent->user_id,
            'child_id' => $child->user_id,
            'marriage_id' => $marriage?->marriage_id,
            'relationship_type' => $relationshipType,
            'lineage_order' => $lineageOrder,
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

        $this->importAdoptedChildren(
            $child,
            $data['adopted_children'] ?? [],
            $source,
            $defaultStatus,
            $path
        );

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
        $canonicalNitAlias = FamilyNitAlias::query()
            ->where('nit', $nit)
            ->lockForUpdate()
            ->first();
        if ($canonicalNitAlias) {
            throw new RuntimeException("{$path}.nit sudah digunakan sebagai alias NIT.");
        }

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
        } else {
            $this->assertManagedSource($user->source, $source, $path);
            if (! $user->is_family_member) {
                throw new RuntimeException("{$path} memakai NIT milik record pasangan eksternal.");
            }

            $user->fill($attributes);
            if ($user->isDirty()) {
                $user->save();
                $this->stats['users_updated']++;
            }
        }

        $this->upsertNitAliases(
            $user,
            $data['nit_aliases'] ?? [],
            $source,
            $defaultStatus,
            $path
        );

        return $user;
    }

    private function upsertNitAliases(
        User $user,
        array $aliases,
        string $source,
        string $defaultStatus,
        string $personPath
    ): void {
        foreach ($aliases as $index => $data) {
            $path = "{$personPath}.nit_aliases[{$index}]";
            $nit = trim($data['nit']);
            $canonicalOwner = User::query()
                ->where('legacy_family_tree_id', $nit)
                ->lockForUpdate()
                ->first();
            if ($canonicalOwner) {
                throw new RuntimeException("{$path}.nit sudah digunakan sebagai NIT canonical.");
            }

            $alias = FamilyNitAlias::query()
                ->where('nit', $nit)
                ->lockForUpdate()
                ->first();
            if ($alias && (int) $alias->user_id !== (int) $user->user_id) {
                throw new RuntimeException("{$path}.nit sudah dimiliki anggota keluarga lain.");
            }

            $attributes = [
                'user_id' => $user->user_id,
                'nit' => $nit,
                'source_page' => $this->nullableString($data['source_page'] ?? null),
                'source_notes' => $this->nullableString($data['source_notes'] ?? null),
                'source' => $source,
                'verification_status' => $data['verification_status'] ?? $defaultStatus,
            ];

            if (! $alias) {
                FamilyNitAlias::create($attributes);
                $this->stats['aliases_created']++;

                continue;
            }

            $this->assertManagedSource($alias->source, $source, $path);
            $alias->fill($attributes);
            if ($alias->isDirty()) {
                $alias->save();
                $this->stats['aliases_updated']++;
            }
        }
    }

    private function findFamilyMemberByNit(string $nit, bool $lock = false): ?User
    {
        $nit = trim($nit);
        $query = User::query()
            ->where('is_family_member', true)
            ->where(function ($query) use ($nit) {
                $query->where('legacy_family_tree_id', $nit)
                    ->orWhereHas('nitAliases', fn ($aliases) => $aliases->where('nit', $nit));
            });

        if ($lock) {
            $query->lockForUpdate();
        }

        $matches = $query->limit(2)->get();

        if ($matches->count() > 1) {
            throw new RuntimeException("NIT {$nit} ambigu antara NIT canonical dan alias.");
        }

        return $matches->first();
    }

    private function personFacts(
        array $data,
        string $source,
        string $defaultStatus
    ): array {
        return [
            'full_name' => trim($data['full_name']),
            'gender' => $data['gender'] ?? null,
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

        $schemaVersion = $dataset['schema_version'] ?? null;
        if (! is_int($schemaVersion) || ! in_array($schemaVersion, self::SUPPORTED_SCHEMA_VERSIONS, true)) {
            throw new InvalidArgumentException('dataset.schema_version harus bernilai integer 2 atau 3.');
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

            $this->validatePerson($root, "roots[{$index}]", true, $seenNits, $schemaVersion);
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
        array &$seenNits,
        int $schemaVersion
    ): void {
        $allowed = [
            'nit',
            'full_name',
            'address',
            'birth_year',
            'source_page',
            'source_notes',
            'verification_status',
            'gender',
            'marriages',
            'adopted_children',
        ];
        if ($schemaVersion >= 3) {
            $allowed[] = 'nit_aliases';
        }
        if ($isRoot) {
            $allowed[] = 'family_tree_id';
        } else {
            array_push($allowed, 'relationship_type', 'lineage_order', 'child_order');
        }
        $this->assertAllowedKeys($person, $allowed, $path);

        $this->assertRequiredString($person, 'nit', $path);
        $this->assertRequiredString($person, 'full_name', $path);
        $nit = trim($person['nit']);
        if (isset($seenNits[$nit])) {
            throw new InvalidArgumentException("{$path}.nit duplikat dalam payload.");
        }
        $seenNits[$nit] = true;

        if ($schemaVersion >= 3) {
            $this->validateNitAliases(
                $person['nit_aliases'] ?? [],
                $path,
                $seenNits
            );
        }

        if ($isRoot) {
            $this->assertRequiredString($person, 'family_tree_id', $path);
            if (preg_match('/^\d+$/', $person['family_tree_id']) !== 1) {
                throw new InvalidArgumentException("{$path}.family_tree_id harus berupa root angka tanpa titik.");
            }
        }

        $this->validateOptionalPersonFields($person, $path);
        $marriages = $person['marriages'] ?? [];
        if (! is_array($marriages) || ! array_is_list($marriages)) {
            throw new InvalidArgumentException("{$path}.marriages harus berupa list.");
        }

        $orders = [];
        $lineageOrders = [];
        foreach ($marriages as $index => $marriage) {
            if (! is_array($marriage)) {
                throw new InvalidArgumentException("{$path}.marriages[{$index}] harus berupa object.");
            }
            $this->validateMarriage(
                $marriage,
                "{$path}.marriages[{$index}]",
                $seenNits,
                $schemaVersion,
                $nit,
                $lineageOrders
            );
            $order = $marriage['marriage_order'];
            if (isset($orders[$order])) {
                throw new InvalidArgumentException("{$path}.marriages mempunyai marriage_order duplikat.");
            }
            $orders[$order] = true;
        }

        $adoptedChildren = $person['adopted_children'] ?? [];
        if (! is_array($adoptedChildren) || ! array_is_list($adoptedChildren)) {
            throw new InvalidArgumentException("{$path}.adopted_children harus berupa list.");
        }

        foreach ($adoptedChildren as $index => $child) {
            $this->validateChild(
                $child,
                "{$path}.adopted_children[{$index}]",
                false,
                $seenNits,
                $schemaVersion,
                $nit,
                $lineageOrders
            );
        }
    }

    private function validateMarriage(
        array $marriage,
        string $path,
        array &$seenNits,
        int $schemaVersion,
        string $parentNit,
        array &$lineageOrders
    ): void {
        $allowed = [
            'marriage_order',
            'member_role',
            'spouse_role',
            'source_page',
            'verification_status',
            'spouse',
            'children',
        ];
        if ($schemaVersion >= 3) {
            $allowed[] = 'spouse_nit';
        }
        $this->assertAllowedKeys(
            $marriage,
            $allowed,
            $path
        );
        $this->assertPositiveInteger($marriage['marriage_order'] ?? null, "{$path}.marriage_order");
        $this->assertOptionalString($marriage, 'source_page', $path, 255);
        if (array_key_exists('verification_status', $marriage)) {
            $this->assertVerificationStatus($marriage['verification_status'], "{$path}.verification_status");
        }
        $this->validateMarriageRoles($marriage, $path);

        if (array_key_exists('spouse', $marriage) && array_key_exists('spouse_nit', $marriage)) {
            throw new InvalidArgumentException(
                "{$path}.spouse dan {$path}.spouse_nit tidak boleh dikirim bersamaan."
            );
        }

        if (array_key_exists('spouse_nit', $marriage)) {
            $this->assertRequiredString($marriage, 'spouse_nit', $path);
        }

        $spouse = $marriage['spouse'] ?? null;
        if ($spouse !== null) {
            if (! is_array($spouse)) {
                throw new InvalidArgumentException("{$path}.spouse harus berupa object atau null.");
            }
            $this->assertAllowedKeys(
                $spouse,
                ['full_name', 'gender', 'address', 'birth_year', 'source_page', 'source_notes', 'verification_status'],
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
            $this->validateChild(
                $child,
                "{$path}.children[{$index}]",
                true,
                $seenNits,
                $schemaVersion,
                $parentNit,
                $lineageOrders
            );
            $order = $child['child_order'];
            if (isset($orders[$order])) {
                throw new InvalidArgumentException("{$path}.children mempunyai child_order duplikat.");
            }
            $orders[$order] = true;
        }
    }

    private function validateNitAliases(mixed $aliases, string $personPath, array &$seenNits): void
    {
        if (! is_array($aliases) || ! array_is_list($aliases)) {
            throw new InvalidArgumentException("{$personPath}.nit_aliases harus berupa list.");
        }

        foreach ($aliases as $index => $alias) {
            $path = "{$personPath}.nit_aliases[{$index}]";
            if (! is_array($alias)) {
                throw new InvalidArgumentException("{$path} harus berupa object.");
            }

            $this->assertAllowedKeys(
                $alias,
                ['nit', 'source_page', 'source_notes', 'verification_status'],
                $path
            );
            $this->assertRequiredString($alias, 'nit', $path);
            $this->assertOptionalString($alias, 'source_page', $path, 255);
            $this->assertOptionalString($alias, 'source_notes', $path, null);
            if (array_key_exists('verification_status', $alias)) {
                $this->assertVerificationStatus(
                    $alias['verification_status'],
                    "{$path}.verification_status"
                );
            }

            $nit = trim($alias['nit']);
            if (isset($seenNits[$nit])) {
                throw new InvalidArgumentException("{$path}.nit duplikat dalam payload.");
            }
            $seenNits[$nit] = true;
        }
    }

    private function validateChild(
        mixed $child,
        string $path,
        bool $insideMarriage,
        array &$seenNits,
        int $schemaVersion,
        string $parentNit,
        array &$lineageOrders
    ): void {
        if (! is_array($child)) {
            throw new InvalidArgumentException("{$path} harus berupa object.");
        }

        $this->validatePerson($child, $path, false, $seenNits, $schemaVersion);

        if (! array_key_exists('relationship_type', $child)) {
            throw new InvalidArgumentException("{$path}.relationship_type wajib pada schema version 2 atau 3.");
        }

        $relationshipType = $this->normalizeRelationshipType(
            $child['relationship_type'],
            "{$path}.relationship_type"
        );

        if (! $insideMarriage && $relationshipType !== $this->adoptedType()) {
            throw new InvalidArgumentException("{$path} tanpa marriage harus memakai relationship_type adopted.");
        }

        if ($insideMarriage) {
            $this->assertPositiveInteger($child['child_order'] ?? null, "{$path}.child_order");
        } elseif (array_key_exists('child_order', $child) && $child['child_order'] !== null) {
            throw new InvalidArgumentException("{$path}.child_order harus null atau tidak dikirim untuk adoption branch.");
        }

        $lineageOrder = $this->resolveLineageOrderFromNit(
            $parentNit,
            $child,
            $path
        );
        if (isset($lineageOrders[$lineageOrder])) {
            throw new InvalidArgumentException(
                "{$path}.lineage_order bertabrakan dengan {$lineageOrders[$lineageOrder]}."
            );
        }
        $lineageOrders[$lineageOrder] = $path;
    }

    private function validateOptionalPersonFields(array $data, string $path): void
    {
        $this->assertOptionalString($data, 'address', $path, 255);
        $this->assertOptionalString($data, 'source_page', $path, 255);
        $this->assertOptionalString($data, 'source_notes', $path, null);
        $this->assertNullableEnum($data, 'gender', self::GENDERS, $path);

        if (isset($data['birth_year']) && preg_match('/^\d{4}$/', (string) $data['birth_year']) !== 1) {
            throw new InvalidArgumentException("{$path}.birth_year harus null atau empat digit.");
        }
        if (array_key_exists('verification_status', $data)) {
            $this->assertVerificationStatus($data['verification_status'], "{$path}.verification_status");
        }
    }

    private function resolveLineageOrder(User $parent, array $data, string $path): int
    {
        return $this->resolveLineageOrderFromNit(
            (string) $parent->legacy_family_tree_id,
            $data,
            $path
        );
    }

    private function resolveLineageOrderFromNit(
        string $parentNit,
        array $data,
        string $path
    ): int {
        $parentNit = trim($parentNit);
        $childNit = trim((string) ($data['nit'] ?? ''));
        $derivedOrder = null;
        if (
            $parentNit !== ''
            && preg_match('/^'.preg_quote($parentNit, '/').'\.([1-9][0-9]*)$/D', $childNit, $matches) === 1
        ) {
            $derivedOrder = (int) $matches[1];
            $this->assertPositiveLineageOrder($derivedOrder, "{$path}.lineage_order");
        }

        if (array_key_exists('lineage_order', $data)) {
            $this->assertPositiveLineageOrder($data['lineage_order'], "{$path}.lineage_order");

            if ($derivedOrder !== null && (int) $data['lineage_order'] !== $derivedOrder) {
                throw new InvalidArgumentException(
                    "{$path}.lineage_order harus sama dengan suffix NIT sumber ({$derivedOrder})."
                );
            }

            return (int) $data['lineage_order'];
        }

        if ($derivedOrder !== null) {
            return $derivedOrder;
        }

        throw new InvalidArgumentException(
            "{$path}.lineage_order wajib karena NIT child tidak dapat dipetakan langsung dari NIT parent."
        );
    }

    private function normalizeRelationshipType(mixed $value, string $path): string
    {
        $normalized = $this->relationshipTypeValue($value);
        $supported = [$this->biologicalType(), $this->adoptedType()];
        if ($normalized === null || ! in_array($normalized, $supported, true)) {
            throw new InvalidArgumentException(
                "{$path} harus salah satu: ".implode(', ', $supported).'.'
            );
        }

        return $normalized;
    }

    private function relationshipTypeValue(mixed $value): ?string
    {
        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }

        return is_string($value) ? strtolower(trim($value)) : null;
    }

    private function biologicalType(): string
    {
        return $this->relationshipTypeValue(ParentChildRelationshipType::BIOLOGICAL) ?? 'biological';
    }

    private function adoptedType(): string
    {
        return $this->relationshipTypeValue(ParentChildRelationshipType::ADOPTED) ?? 'adopted';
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

    private function assertPositiveLineageOrder($value, string $path): void
    {
        if (! is_int($value) || $value < 1 || $value > 4294967295) {
            throw new InvalidArgumentException("{$path} harus berupa unsigned integer positif.");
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

    private function validateMarriageRoles(array $marriage, string $path): void
    {
        $this->assertNullableEnum($marriage, 'member_role', self::MARRIAGE_ROLES, $path);
        $this->assertNullableEnum($marriage, 'spouse_role', self::MARRIAGE_ROLES, $path);

        $memberRole = $marriage['member_role'] ?? null;
        $spouseRole = $marriage['spouse_role'] ?? null;
        if ($memberRole === null && $spouseRole === null) {
            return;
        }

        if (
            ! is_string($memberRole)
            || ! is_string($spouseRole)
            || $memberRole === $spouseRole
        ) {
            throw new InvalidArgumentException(
                "{$path}.member_role dan {$path}.spouse_role harus husband/wife yang saling melengkapi atau keduanya null."
            );
        }
    }

    /**
     * @param  array<int, string>  $allowed
     */
    private function assertNullableEnum(
        array $data,
        string $key,
        array $allowed,
        string $path
    ): void {
        if (! array_key_exists($key, $data) || $data[$key] === null) {
            return;
        }

        if (! is_string($data[$key]) || ! in_array($data[$key], $allowed, true)) {
            throw new InvalidArgumentException(
                "{$path}.{$key} harus salah satu: ".implode(', ', $allowed).', atau null.'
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

    private function nullableInt($value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
