<?php

namespace App\Services;

use App\Enums\MarriageRole;
use App\Enums\ParentChildRelationshipType;
use App\Enums\PersonGender;
use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FamilyTreeRepairService
{
    public function __construct(private readonly FamilyTreeIdService $ids) {}

    public function analyze(): array
    {
        return $this->analyzeSnapshot($this->snapshot());
    }

    public function apply(): array
    {
        return DB::transaction(function () {
            $report = $this->analyzeSnapshot($this->snapshot(true));

            if ($report['errors'] !== []) {
                return $report;
            }

            $this->applyPlan($report['plan']);
            $report['applied'] = true;

            return $report;
        });
    }

    /**
     * Normalize one explicit parent-child family only. Runtime CRUD must use
     * this method so invalid data in an unrelated family cannot block or be
     * rewritten by the current actor's request.
     */
    public function applyForRoot(int $rootId): array
    {
        return DB::transaction(function () use ($rootId) {
            User::query()->lockForUpdate()->findOrFail($rootId);
            $report = $this->analyzeSnapshot(
                $this->snapshotForRoot($rootId, true),
                true
            );

            if ($report['errors'] !== []) {
                return $report;
            }

            $this->applyPlan($report['plan']);
            $report['applied'] = true;

            return $report;
        }, 3);
    }

    private function snapshot(bool $lock = false): array
    {
        $users = User::query()->orderBy('user_id');
        $marriages = Marriage::query()->orderBy('marriage_id');
        $relations = ParentChildRelation::query()->orderBy('id');

        if ($lock) {
            $users->lockForUpdate();
            $marriages->lockForUpdate();
            $relations->lockForUpdate();
        }

        return [
            'users' => $users->get(),
            'marriages' => $marriages->get(),
            'relations' => $relations->get(),
        ];
    }

    private function snapshotForRoot(int $rootId, bool $lock = false): array
    {
        $memberIds = $this->descendantIdsFromRoot($rootId);
        $spouseIds = Marriage::query()
            ->whereIn('member_id', $memberIds)
            ->whereNotNull('spouse_id')
            ->pluck('spouse_id')
            ->map(fn ($spouseId) => (int) $spouseId)
            ->all();
        $userIds = array_values(array_unique(array_merge($memberIds, $spouseIds)));

        $users = User::query()->whereIn('user_id', $userIds)->orderBy('user_id');
        $marriages = Marriage::query()
            ->whereIn('member_id', $memberIds)
            ->orderBy('marriage_id');
        $relations = ParentChildRelation::query()
            ->whereIn('parent_id', $memberIds)
            ->orderBy('id');

        if ($lock) {
            $users->lockForUpdate();
            $marriages->lockForUpdate();
            $relations->lockForUpdate();
        }

        return [
            'users' => $users->get(),
            'marriages' => $marriages->get(),
            'relations' => $relations->get(),
        ];
    }

    /** @return array<int> */
    private function descendantIdsFromRoot(int $rootId): array
    {
        $visited = [$rootId => true];
        $frontier = [$rootId];

        while ($frontier !== []) {
            $children = ParentChildRelation::query()
                ->whereIn('parent_id', $frontier)
                ->pluck('child_id')
                ->map(fn ($childId) => (int) $childId)
                ->all();
            $frontier = [];

            foreach ($children as $childId) {
                if (! isset($visited[$childId])) {
                    $visited[$childId] = true;
                    $frontier[] = $childId;
                }
            }
        }

        return array_map('intval', array_keys($visited));
    }

    private function analyzeSnapshot(
        array $snapshot,
        bool $checkOutsideScope = false
    ): array {
        /** @var Collection<int, User> $users */
        $users = $snapshot['users'];
        /** @var Collection<int, Marriage> $marriages */
        $marriages = $snapshot['marriages'];
        /** @var Collection<int, ParentChildRelation> $relations */
        $relations = $snapshot['relations'];

        $usersById = $users->keyBy(fn (User $user) => (int) $user->getKey());
        $marriagesById = $marriages->keyBy(fn (Marriage $marriage) => (int) $marriage->getKey());
        $errors = [];
        $warnings = [];
        $marriageIssues = [];
        $marriagesByMember = collect();
        $relationsByMarriage = collect();
        $adoptedRelationsByParent = collect();
        $memberIds = [];
        $spouseIds = [];
        $marriageOrderOwners = [];
        $marriagePairOwners = [];
        $wifeMarriagesByUser = [];
        $unclassifiedMarriageCount = 0;

        foreach ($users as $user) {
            $gender = $this->rawNullableString($user, 'gender');

            if ($gender !== null && ! in_array($gender, PersonGender::values(), true)) {
                $errors[] = "Invalid gender for user {$user->user_id}: {$gender}.";
            }
        }

        foreach ($marriages as $marriage) {
            $marriageId = (int) $marriage->getKey();
            $memberId = (int) $marriage->member_id;
            $spouseId = $marriage->spouse_id === null ? null : (int) $marriage->spouse_id;
            $marriageOrder = (int) $marriage->marriage_order;

            if ($this->isTestingSource($marriage->source)) {
                $errors[] = "Testing marriage {$marriageId} is connected to the production graph.";
            }

            if (! $usersById->has($memberId)) {
                $errors[] = "Orphan marriage {$marriageId}: member {$memberId} does not exist.";
            } else {
                $memberIds[$memberId] = true;
            }

            if ($spouseId !== null) {
                $spouseIds[$spouseId] = true;

                if (! $usersById->has($spouseId)) {
                    $errors[] = "Orphan marriage {$marriageId}: spouse {$spouseId} does not exist.";
                }

                if ($spouseId === $memberId) {
                    $errors[] = "Invalid marriage {$marriageId}: member and spouse are the same user.";
                    $marriageIssues[] = $this->marriageIssue(
                        $marriage,
                        $usersById,
                        'self_marriage',
                        'Member dan spouse menunjuk person yang sama.',
                        'Hapus atau koreksi marriage secara manual berdasarkan sumber terverifikasi.',
                        'error'
                    );
                }

                $pairKey = min($memberId, $spouseId).':'.max($memberId, $spouseId);
                if (isset($marriagePairOwners[$pairKey])) {
                    $errors[] = "Duplicate or inverse marriage pair in {$marriagePairOwners[$pairKey]} and {$marriageId}.";
                    $marriageIssues[] = $this->marriageIssue(
                        $marriage,
                        $usersById,
                        'duplicate_pair',
                        "Pasangan person yang sama sudah tersimpan pada marriage {$marriagePairOwners[$pairKey]}.",
                        'Kurasi dan pertahankan hanya satu marriage kanonis; jangan menggabungkan berdasarkan nama.',
                        'error'
                    );
                } else {
                    $marriagePairOwners[$pairKey] = $marriageId;
                }
            }

            if ($marriageOrder < 1) {
                $errors[] = "Invalid marriage {$marriageId}: marriage_order must be positive.";
            }

            $orderKey = $memberId.':'.$marriageOrder;
            if (isset($marriageOrderOwners[$orderKey])) {
                $errors[] = "Marriage-order collision for member {$memberId}, order {$marriageOrder}.";
            } else {
                $marriageOrderOwners[$orderKey] = $marriageId;
            }

            if ($usersById->has($memberId) && $marriageOrder > 0) {
                $group = $marriagesByMember->get($memberId, collect());
                $group->push($marriage);
                $marriagesByMember->put($memberId, $group);
            }

            $roleAudit = $this->auditMarriageRoles($marriage, $usersById);
            $errors = array_merge($errors, $roleAudit['errors']);
            $marriageIssues = array_merge($marriageIssues, $roleAudit['issues']);

            if ($roleAudit['unclassified']) {
                $unclassifiedMarriageCount++;
            }

            if ($roleAudit['wife_user_id'] !== null) {
                $wifeMarriagesByUser[$roleAudit['wife_user_id']][] = $marriageId;
            }
        }

        foreach ($wifeMarriagesByUser as $wifeUserId => $marriageIds) {
            $marriageIds = array_values(array_unique($marriageIds));

            if (count($marriageIds) < 2) {
                continue;
            }

            $errors[] = sprintf(
                'Invalid wife role for user %d: classified in multiple marriages (%s).',
                $wifeUserId,
                implode(', ', $marriageIds)
            );

            foreach ($marriageIds as $marriageId) {
                /** @var Marriage|null $marriage */
                $marriage = $marriagesById->get($marriageId);
                if ($marriage instanceof Marriage) {
                    $marriageIssues[] = $this->marriageIssue(
                        $marriage,
                        $usersById,
                        'wife_multiple_husbands',
                        "Person {$wifeUserId} diklasifikasikan sebagai wife pada lebih dari satu marriage.",
                        'Verifikasi sumber dan koreksi role marriage secara manual.',
                        'error'
                    );
                }
            }
        }

        if ($unclassifiedMarriageCount > 0) {
            $warnings[] = sprintf(
                '%d marriage belum mempunyai klasifikasi husband/wife dan memerlukan kurasi manual.',
                $unclassifiedMarriageCount
            );
        }

        $childOwners = [];
        $validChildIds = [];
        $adjacency = [];
        $parentByChild = [];
        $lineageOrderOwners = [];

        foreach ($relations as $relation) {
            $relationId = (int) $relation->getKey();
            $parentId = (int) $relation->parent_id;
            $childId = (int) $relation->child_id;
            $marriageId = $relation->marriage_id === null ? null : (int) $relation->marriage_id;
            $relationshipType = $this->relationshipTypeValue(
                $relation->getRawOriginal('relationship_type')
            );
            $lineageOrder = $this->nullableInt($relation->lineage_order);

            $parentExists = $usersById->has($parentId);
            $childExists = $usersById->has($childId);

            if (! $parentExists) {
                $errors[] = "Orphan relation {$relationId}: parent {$parentId} does not exist.";
            }

            if (! $childExists) {
                $errors[] = "Orphan relation {$relationId}: child {$childId} does not exist.";
            }

            if ($parentId === $childId) {
                $errors[] = "Cycle detected in relation {$relationId}: a user cannot be its own child.";
            }

            if ($parentExists && $childExists) {
                $memberIds[$parentId] = true;
                $memberIds[$childId] = true;
                $adjacency[$parentId][] = $childId;
                $parentByChild[$childId] ??= $parentId;
            }

            if (isset($childOwners[$childId])) {
                $errors[] = "Parent collision: child {$childId} appears in more than one relation.";
            } else {
                $childOwners[$childId] = $relationId;
            }

            if (! in_array($relationshipType, [$this->biologicalType(), $this->adoptedType()], true)) {
                $errors[] = "Unresolved relation {$relationId}: relationship_type is not assigned or invalid; curate it explicitly.";
            }

            if ($lineageOrder === null || $lineageOrder < 1 || $lineageOrder > 4294967295) {
                $errors[] = "Invalid relation {$relationId}: lineage_order must be an unsigned parent-wide order.";
            } else {
                $lineageKey = $parentId.':'.$lineageOrder;
                if (isset($lineageOrderOwners[$lineageKey])) {
                    $errors[] = "Lineage-order collision for parent {$parentId}, order {$lineageOrder}, relations {$lineageOrderOwners[$lineageKey]} and {$relationId}.";
                } else {
                    $lineageOrderOwners[$lineageKey] = $relationId;
                }

                if ($parentExists && $childExists) {
                    $nitOrder = $this->lineageOrderFromNits(
                        $usersById->get($parentId)?->legacy_family_tree_id,
                        $usersById->get($childId)?->legacy_family_tree_id
                    );
                    if ($nitOrder !== null && $nitOrder !== $lineageOrder) {
                        $errors[] = "NIT-lineage mismatch in relation {$relationId}: NIT implies {$nitOrder}, relation stores {$lineageOrder}.";
                    }
                }
            }

            if ($marriageId === null) {
                if ($relationshipType !== $this->adoptedType()) {
                    $errors[] = "Invalid relation {$relationId}: only adopted children may omit marriage_id.";
                }
                if ($relation->child_order !== null) {
                    $errors[] = "Invalid relation {$relationId}: marriage-less adoption must have child_order null.";
                }

                if (
                    $parentExists
                    && $childExists
                    && $relationshipType === $this->adoptedType()
                    && $lineageOrder !== null
                    && $lineageOrder > 0
                ) {
                    $validChildIds[$childId] = true;
                    $group = $adoptedRelationsByParent->get($parentId, collect());
                    $group->push($relation);
                    $adoptedRelationsByParent->put($parentId, $group);
                }

                continue;
            }

            /** @var Marriage|null $marriage */
            $marriage = $marriagesById->get($marriageId);
            if (! $marriage) {
                $errors[] = "Orphan relation {$relationId}: marriage {$marriageId} does not exist.";

                continue;
            }

            if ((int) $marriage->member_id !== $parentId) {
                $errors[] = "Relation {$relationId} parent does not match marriage {$marriageId} member.";

                continue;
            }

            if (
                ! $parentExists
                || ! $childExists
                || ! in_array($relationshipType, [$this->biologicalType(), $this->adoptedType()], true)
                || $lineageOrder === null
                || $lineageOrder < 1
            ) {
                continue;
            }

            $validChildIds[$childId] = true;
            $group = $relationsByMarriage->get($marriageId, collect());
            $group->push($relation);
            $relationsByMarriage->put($marriageId, $group);
        }

        foreach ($this->detectCycles($adjacency) as $cycle) {
            $errors[] = $cycle;
        }

        $this->validateMarriageKinship($marriages, $usersById, $parentByChild, $errors);

        $nitOwners = [];
        foreach ($users as $user) {
            $userId = (int) $user->getKey();
            $alreadyStructuralMember = isset($memberIds[$userId]);
            $nit = trim((string) $user->legacy_family_tree_id);

            if ($this->isTestingSource($user->source)) {
                $errors[] = "Testing user {$userId} is connected to the production graph.";
            }

            if ($user->parent_id !== null && ! isset($childOwners[$userId])) {
                $warnings[] = "Orphan user {$userId}: legacy parent_id has no explicit parent-child relation.";
            }

            if ((bool) $user->is_family_member) {
                if ($alreadyStructuralMember || ! $checkOutsideScope) {
                    $memberIds[$userId] = true;
                }

                if ($nit === '') {
                    $errors[] = "Core family member {$userId} has no NIT; repair will not invent or copy a credential.";
                } elseif (isset($nitOwners[$nit])) {
                    $errors[] = "Duplicate NIT {$nit} belongs to users {$nitOwners[$nit]} and {$userId}.";
                } else {
                    $nitOwners[$nit] = $userId;
                }
            } elseif ($nit !== '') {
                $warnings[] = "External spouse user {$userId} unexpectedly has NIT {$nit}.";
            }

            if ((bool) $user->is_family_member && isset($spouseIds[$userId]) && ! $alreadyStructuralMember) {
                $warnings[] = "User {$userId} is spouse-only but is_family_member is true.";
            }
        }

        [$userPlan, $relationPlan, $rootIds] = $this->buildPlan(
            $usersById,
            $marriagesByMember,
            $relationsByMarriage,
            $adoptedRelationsByParent,
            $memberIds,
            $validChildIds,
            $errors
        );

        $this->detectPlannedIdCollisions(
            $usersById,
            $userPlan,
            $errors,
            $checkOutsideScope
        );

        if (count($rootIds) > 1) {
            $warnings[] = sprintf('Multiple explicit roots detected: %d.', count($rootIds));
        }

        $renumberedRelations = 0;
        foreach ($relationPlan as $relationId => $assignment) {
            $relation = $relations->first(fn (ParentChildRelation $item) => (int) $item->getKey() === $relationId);
            if ($relation && $this->nullableInt($relation->child_order) !== $assignment['child_order']) {
                $renumberedRelations++;
            }
        }

        $idChanges = 0;
        $levelChanges = 0;
        $legacyCacheChanges = 0;
        $changes = [];
        foreach ($userPlan as $userId => $assignment) {
            /** @var User $user */
            $user = $usersById->get($userId);
            $reasons = [];

            if ((string) $user->family_tree_id !== $assignment['family_tree_id']) {
                $idChanges++;
                $reasons[] = 'family_tree_id mismatch';
            }

            if ((int) $user->level !== $assignment['level']) {
                $levelChanges++;
                $reasons[] = 'level mismatch';
            }

            if (
                $this->nullableInt($user->parent_id) !== $assignment['parent_id']
                || $this->nullableInt($user->parent_marriage_id) !== $assignment['parent_marriage_id']
                || $this->nullableInt($user->child_order) !== $assignment['child_order']
            ) {
                $legacyCacheChanges++;
                $reasons[] = 'legacy relation cache mismatch';
            }

            $relationId = $assignment['relation_id'] ?? null;
            $relationAssignment = $relationId === null ? null : ($relationPlan[$relationId] ?? null);
            $relation = $relationId === null
                ? null
                : $relations->first(fn (ParentChildRelation $item) => (int) $item->getKey() === $relationId);
            if (
                $relation instanceof ParentChildRelation
                && $relationAssignment !== null
                && $this->nullableInt($relation->child_order) !== $relationAssignment['child_order']
            ) {
                $reasons[] = 'child_order requires normalization';
            }

            if ($reasons !== []) {
                $changes[] = [
                    'user_id' => $userId,
                    'nit' => $user->legacy_family_tree_id,
                    'old_family_tree_id' => $user->family_tree_id,
                    'expected_family_tree_id' => $assignment['family_tree_id'],
                    'parent_id' => $assignment['parent_id'],
                    'relation_id' => $relationId,
                    'marriage_id' => $assignment['marriage_id'] ?? null,
                    'marriage_order' => $assignment['marriage_order'] ?? null,
                    'relationship_type' => $assignment['relationship_type'] ?? null,
                    'lineage_order' => $assignment['lineage_order'] ?? null,
                    'child_order' => $assignment['child_order'],
                    'reason' => implode('; ', array_values(array_unique($reasons))),
                ];
            }
        }

        return [
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
            'marriage_issues' => $this->uniqueMarriageIssues($marriageIssues),
            'stats' => [
                'users' => $users->count(),
                'marriages' => $marriages->count(),
                'relations' => $relations->count(),
                'roots' => count($rootIds),
                'planned_users' => count($userPlan),
                'renumbered_relations' => $renumberedRelations,
                'id_changes' => $idChanges,
                'level_changes' => $levelChanges,
                'legacy_cache_changes' => $legacyCacheChanges,
                'unclassified_marriages' => $unclassifiedMarriageCount,
                'marriage_role_issues' => count($this->uniqueMarriageIssues($marriageIssues)),
            ],
            'plan' => [
                'users' => $userPlan,
                'relations' => $relationPlan,
            ],
            'changes' => $changes,
            'applied' => false,
        ];
    }

    /**
     * Audit husband/wife semantics without changing legacy rows. Gender is an
     * optional person fact; an explicit role remains valid when gender is null.
     *
     * @return array{errors: array<int, string>, issues: array<int, array<string, mixed>>, unclassified: bool, wife_user_id: int|null}
     */
    private function auditMarriageRoles(Marriage $marriage, Collection $usersById): array
    {
        $marriageId = (int) $marriage->getKey();
        $memberRole = $this->rawNullableString($marriage, 'member_role');
        $spouseRole = $this->rawNullableString($marriage, 'spouse_role');
        $errors = [];
        $issues = [];
        $member = $usersById->get((int) $marriage->member_id);
        $spouse = $marriage->spouse_id === null
            ? null
            : $usersById->get((int) $marriage->spouse_id);
        $memberGender = $member instanceof User
            ? $this->rawNullableString($member, 'gender')
            : null;
        $spouseGender = $spouse instanceof User
            ? $this->rawNullableString($spouse, 'gender')
            : null;

        if ($memberGender !== null && ! in_array($memberGender, PersonGender::values(), true)) {
            $errors[] = "Invalid gender for user {$marriage->member_id}: {$memberGender}.";
            $issues[] = $this->marriageIssue(
                $marriage,
                $usersById,
                'invalid_member_gender',
                'Nilai gender member bukan male, female, atau null.',
                'Kurasi fakta gender person dari sumber terverifikasi; jangan menebak dari role.',
                'error'
            );
        }

        if (
            $spouseGender !== null
            && ! in_array($spouseGender, PersonGender::values(), true)
        ) {
            $errors[] = "Invalid gender for user {$marriage->spouse_id}: {$spouseGender}.";
            $issues[] = $this->marriageIssue(
                $marriage,
                $usersById,
                'invalid_spouse_gender',
                'Nilai gender spouse bukan male, female, atau null.',
                'Kurasi fakta gender person dari sumber terverifikasi; jangan menebak dari role.',
                'error'
            );
        }

        if ($memberRole === null && $spouseRole === null) {
            return [
                'errors' => $errors,
                'issues' => array_merge($issues, [
                    $this->marriageIssue(
                        $marriage,
                        $usersById,
                        'unclassified_marriage',
                        'Marriage belum mempunyai klasifikasi husband/wife.',
                        'Tentukan member_role dari sumber terverifikasi; spouse_role dihitung sebagai kebalikannya.',
                        'warning'
                    ),
                ]),
                'unclassified' => true,
                'wife_user_id' => null,
            ];
        }

        $validRoles = MarriageRole::values();
        if (
            ($memberRole !== null && ! in_array($memberRole, $validRoles, true))
            || ($spouseRole !== null && ! in_array($spouseRole, $validRoles, true))
        ) {
            $errors[] = "Invalid marriage role value in marriage {$marriageId}.";
            $issues[] = $this->marriageIssue(
                $marriage,
                $usersById,
                'invalid_role',
                'Nilai member_role atau spouse_role bukan husband/wife.',
                'Kurasi kedua role secara manual menggunakan nilai canonical.',
                'error'
            );

            return compact('errors', 'issues') + [
                'unclassified' => false,
                'wife_user_id' => null,
            ];
        }

        if ($memberRole === null || $spouseRole === null) {
            $errors[] = "Incomplete marriage role pair in marriage {$marriageId}.";
            $issues[] = $this->marriageIssue(
                $marriage,
                $usersById,
                'incomplete_role_pair',
                'Hanya salah satu sisi marriage yang mempunyai role.',
                'Isi member_role secara eksplisit lalu hitung spouse_role sebagai kebalikannya.',
                'error'
            );

            return compact('errors', 'issues') + [
                'unclassified' => false,
                'wife_user_id' => null,
            ];
        }

        if ($memberRole === $spouseRole) {
            $errors[] = "Non-complementary marriage roles in marriage {$marriageId}.";
            $issues[] = $this->marriageIssue(
                $marriage,
                $usersById,
                'non_complementary_roles',
                'member_role dan spouse_role harus saling berlawanan.',
                'Kurasi member_role; backend harus menghasilkan spouse_role yang berlawanan.',
                'error'
            );

            return compact('errors', 'issues') + [
                'unclassified' => false,
                'wife_user_id' => null,
            ];
        }

        if ($this->genderContradictsRole($memberGender, $memberRole)) {
            $errors[] = "Gender-role mismatch for marriage {$marriageId} member {$marriage->member_id}.";
            $issues[] = $this->marriageIssue(
                $marriage,
                $usersById,
                'member_gender_role_mismatch',
                'Gender member bertentangan dengan member_role.',
                'Verifikasi dan koreksi fakta gender atau role tanpa menebak dari nama.',
                'error'
            );
        }

        if ($this->genderContradictsRole($spouseGender, $spouseRole)) {
            $errors[] = "Gender-role mismatch for marriage {$marriageId} spouse {$marriage->spouse_id}.";
            $issues[] = $this->marriageIssue(
                $marriage,
                $usersById,
                'spouse_gender_role_mismatch',
                'Gender spouse bertentangan dengan spouse_role.',
                'Verifikasi dan koreksi fakta gender atau role tanpa menebak dari nama.',
                'error'
            );
        }

        $wifeUserId = $memberRole === MarriageRole::WIFE->value
            ? (int) $marriage->member_id
            : ($marriage->spouse_id === null ? null : (int) $marriage->spouse_id);

        return [
            'errors' => $errors,
            'issues' => $issues,
            'unclassified' => false,
            'wife_user_id' => $wifeUserId,
        ];
    }

    private function genderContradictsRole(?string $gender, string $role): bool
    {
        return ($gender === PersonGender::MALE->value && $role === MarriageRole::WIFE->value)
            || ($gender === PersonGender::FEMALE->value && $role === MarriageRole::HUSBAND->value);
    }

    /** @return array<string, mixed> */
    private function marriageIssue(
        Marriage $marriage,
        Collection $usersById,
        string $code,
        string $issue,
        string $recommendedAction,
        string $severity
    ): array {
        /** @var User|null $member */
        $member = $usersById->get((int) $marriage->member_id);
        /** @var User|null $spouse */
        $spouse = $marriage->spouse_id === null
            ? null
            : $usersById->get((int) $marriage->spouse_id);
        [$familyHeadPosition, $familyHeadUserId] = $this->expectedFamilyHead($marriage);

        return [
            'marriage_id' => (int) $marriage->getKey(),
            'member_id' => (int) $marriage->member_id,
            'spouse_id' => $this->nullableInt($marriage->spouse_id),
            'member_name' => $member?->full_name,
            'spouse_name' => $spouse?->full_name,
            'member_gender' => $member instanceof User
                ? $this->rawNullableString($member, 'gender')
                : null,
            'spouse_gender' => $spouse instanceof User
                ? $this->rawNullableString($spouse, 'gender')
                : null,
            'member_role' => $this->rawNullableString($marriage, 'member_role'),
            'spouse_role' => $this->rawNullableString($marriage, 'spouse_role'),
            'family_head_position' => $familyHeadPosition,
            'family_head_user_id' => $familyHeadUserId,
            'code' => $code,
            'severity' => $severity,
            'issue' => $issue,
            'recommended_manual_action' => $recommendedAction,
        ];
    }

    /** @return array{0: string|null, 1: int|null} */
    private function expectedFamilyHead(Marriage $marriage): array
    {
        $memberRole = $this->rawNullableString($marriage, 'member_role');
        $spouseRole = $this->rawNullableString($marriage, 'spouse_role');

        if (
            $memberRole === MarriageRole::HUSBAND->value
            && $spouseRole === MarriageRole::WIFE->value
        ) {
            return ['member', (int) $marriage->member_id];
        }

        if (
            $memberRole === MarriageRole::WIFE->value
            && $spouseRole === MarriageRole::HUSBAND->value
        ) {
            return [
                'spouse',
                $marriage->spouse_id === null ? null : (int) $marriage->spouse_id,
            ];
        }

        return [null, null];
    }

    private function rawNullableString(User|Marriage $model, string $field): ?string
    {
        $value = $model->getRawOriginal($field);

        return $value === null ? null : trim((string) $value);
    }

    /** @param  array<int, array<string, mixed>>  $issues */
    private function uniqueMarriageIssues(array $issues): array
    {
        return collect($issues)
            ->unique(fn (array $issue) => implode(':', [
                $issue['marriage_id'],
                $issue['code'],
                $issue['issue'],
            ]))
            ->values()
            ->all();
    }

    private function buildPlan(
        Collection $usersById,
        Collection $marriagesByMember,
        Collection $relationsByMarriage,
        Collection $adoptedRelationsByParent,
        array $memberIds,
        array $validChildIds,
        array &$errors
    ): array {
        $rootIds = array_values(array_diff(array_keys($memberIds), array_keys($validChildIds)));
        usort($rootIds, function (int $left, int $right) use ($usersById) {
            $leftId = (string) $usersById->get($left)?->family_tree_id;
            $rightId = (string) $usersById->get($right)?->family_tree_id;
            $byFamilyTreeId = strnatcasecmp($leftId, $rightId);

            return $byFamilyTreeId !== 0 ? $byFamilyTreeId : $left <=> $right;
        });

        if ($memberIds !== [] && $rootIds === []) {
            $errors[] = 'No root could be derived from the explicit parent-child graph.';
        }

        $userPlan = [];
        $relationPlan = [];
        $queue = [];

        foreach ($rootIds as $rootId) {
            /** @var User|null $root */
            $root = $usersById->get($rootId);
            if (! $root) {
                continue;
            }

            $rootFamilyTreeId = trim((string) $root->family_tree_id);
            if ($rootFamilyTreeId === '') {
                $errors[] = "Root {$rootId} has no family_tree_id base.";

                continue;
            }

            $this->assignUser($userPlan, [
                'user_id' => $rootId,
                'family_tree_id' => $rootFamilyTreeId,
                'level' => 1,
                'parent_id' => null,
                'parent_marriage_id' => null,
                'child_order' => null,
                'role' => 'member',
            ], $errors);
            $queue[] = $rootId;
        }

        $expanded = [];
        while ($queue !== []) {
            $memberId = array_shift($queue);
            if (isset($expanded[$memberId]) || ! isset($userPlan[$memberId])) {
                continue;
            }
            $expanded[$memberId] = true;

            /** @var User|null $member */
            $member = $usersById->get($memberId);
            if (! $member) {
                continue;
            }

            $memberContext = clone $member;
            $memberContext->family_tree_id = $userPlan[$memberId]['family_tree_id'];
            $memberContext->level = $userPlan[$memberId]['level'];
            $marriages = $marriagesByMember
                ->get($memberId, collect())
                ->sortBy([
                    ['marriage_order', 'asc'],
                    ['marriage_id', 'asc'],
                ]);

            foreach ($marriages as $marriage) {
                $marriageId = (int) $marriage->getKey();
                $marriageOrder = (int) $marriage->marriage_order;
                $spouseId = $marriage->spouse_id === null ? null : (int) $marriage->spouse_id;

                $spouseUser = $spouseId === null ? null : $usersById->get($spouseId);
                if (
                    $spouseUser instanceof User
                    && ! (bool) $spouseUser->is_family_member
                    && $marriageOrder > 0
                ) {
                    $this->assignUser($userPlan, [
                        'user_id' => $spouseId,
                        'family_tree_id' => $this->ids->spouseId($memberContext, $marriageOrder),
                        'level' => $userPlan[$memberId]['level'],
                        'parent_id' => null,
                        'parent_marriage_id' => null,
                        'child_order' => null,
                        'role' => 'spouse',
                    ], $errors);
                }

                $orderedRelations = $this->orderedRelations(
                    $relationsByMarriage->get($marriageId, collect())
                );

                foreach ($orderedRelations as $index => $relation) {
                    $relationId = (int) $relation->getKey();
                    $childId = (int) $relation->child_id;
                    $childOrder = $index + 1;
                    $relationshipType = $this->relationshipTypeValue(
                        $relation->getRawOriginal('relationship_type')
                    );
                    $lineageOrder = (int) $relation->lineage_order;
                    $relationPlan[$relationId] = [
                        'marriage_id' => $marriageId,
                        'relationship_type' => $relationshipType,
                        'lineage_order' => $lineageOrder,
                        'child_order' => $childOrder,
                    ];

                    if (! $usersById->has($childId) || $marriageOrder < 1) {
                        continue;
                    }

                    $this->assignUser($userPlan, [
                        'user_id' => $childId,
                        'family_tree_id' => $this->ids->childId($memberContext, $marriageOrder, $childOrder),
                        'level' => $userPlan[$memberId]['level'] + 1,
                        'parent_id' => $memberId,
                        'parent_marriage_id' => $marriageId,
                        'child_order' => $childOrder,
                        'role' => 'member',
                        'relation_id' => $relationId,
                        'marriage_id' => $marriageId,
                        'marriage_order' => $marriageOrder,
                        'relationship_type' => $relationshipType,
                        'lineage_order' => $lineageOrder,
                    ], $errors);
                    $queue[] = $childId;
                }
            }

            $adoptedRelations = $adoptedRelationsByParent
                ->get($memberId, collect())
                ->sortBy([
                    ['lineage_order', 'asc'],
                    ['id', 'asc'],
                ]);

            foreach ($adoptedRelations as $relation) {
                $relationId = (int) $relation->getKey();
                $childId = (int) $relation->child_id;
                $lineageOrder = (int) $relation->lineage_order;
                $relationshipType = $this->relationshipTypeValue(
                    $relation->getRawOriginal('relationship_type')
                );
                $relationPlan[$relationId] = [
                    'marriage_id' => null,
                    'relationship_type' => $relationshipType,
                    'lineage_order' => $lineageOrder,
                    'child_order' => null,
                ];

                if (! $usersById->has($childId)) {
                    continue;
                }

                $this->assignUser($userPlan, [
                    'user_id' => $childId,
                    'family_tree_id' => $this->ids->adoptionId($memberContext, $lineageOrder),
                    'level' => $userPlan[$memberId]['level'] + 1,
                    'parent_id' => $memberId,
                    'parent_marriage_id' => null,
                    'child_order' => null,
                    'role' => 'member',
                    'relation_id' => $relationId,
                    'marriage_id' => null,
                    'marriage_order' => null,
                    'relationship_type' => $relationshipType,
                    'lineage_order' => $lineageOrder,
                ], $errors);
                $queue[] = $childId;
            }
        }

        foreach (array_keys($memberIds) as $memberId) {
            if (! isset($userPlan[$memberId])) {
                $errors[] = "Orphan or unreachable family member {$memberId}.";
            }
        }

        return [$userPlan, $relationPlan, $rootIds];
    }

    private function assignUser(array &$plan, array $assignment, array &$errors): void
    {
        $userId = $assignment['user_id'];

        if (strlen($assignment['family_tree_id']) > 255) {
            $errors[] = "Generated family_tree_id for user {$userId} exceeds 255 characters.";
        }

        if ($assignment['level'] < 1 || $assignment['level'] > 65535) {
            $errors[] = "Generated level for user {$userId} is outside the supported range.";
        }

        if (isset($plan[$userId]) && $plan[$userId] !== $assignment) {
            $errors[] = "Identity collision: user {$userId} has more than one structural role or parent.";

            return;
        }

        $plan[$userId] = $assignment;
    }

    private function detectPlannedIdCollisions(
        Collection $usersById,
        array $userPlan,
        array &$errors,
        bool $checkOutsideScope
    ): void {
        $owners = [];

        foreach ($userPlan as $userId => $assignment) {
            $familyTreeId = $assignment['family_tree_id'];
            $collisionKey = strtolower($familyTreeId);
            if (isset($owners[$collisionKey]) && $owners[$collisionKey] !== $userId) {
                $errors[] = "Generated family_tree_id collision: {$familyTreeId}.";
            } else {
                $owners[$collisionKey] = $userId;
            }
        }

        foreach ($usersById as $userId => $user) {
            $familyTreeId = trim((string) $user->family_tree_id);
            $collisionKey = strtolower($familyTreeId);

            if (
                $familyTreeId !== ''
                && ! isset($userPlan[$userId])
                && isset($owners[$collisionKey])
                && $owners[$collisionKey] !== $userId
            ) {
                $errors[] = "Generated family_tree_id {$familyTreeId} collides with unplanned user {$userId}.";
            }
        }

        if (! $checkOutsideScope || $owners === []) {
            return;
        }

        $snapshotUserIds = $usersById->keys()->map(fn ($userId) => (int) $userId)->all();
        User::query()
            ->when(
                $snapshotUserIds !== [],
                fn ($query) => $query->whereNotIn('user_id', $snapshotUserIds)
            )
            ->whereNotNull('family_tree_id')
            ->whereIn(DB::raw('LOWER(family_tree_id)'), array_keys($owners))
            ->select(['user_id', 'family_tree_id'])
            ->orderBy('user_id')
            ->get()
            ->each(function (User $user) use ($owners, &$errors): void {
                $familyTreeId = trim((string) $user->family_tree_id);
                $collisionKey = strtolower($familyTreeId);

                if ($familyTreeId !== '' && isset($owners[$collisionKey])) {
                    $errors[] = "Generated family_tree_id {$familyTreeId} collides with user {$user->user_id} outside the repair scope.";
                }
            });
    }

    private function orderedRelations(Collection $relations): Collection
    {
        return $relations->sort(function (ParentChildRelation $left, ParentChildRelation $right) {
            $leftOrder = $this->sortableOrder($left->child_order);
            $rightOrder = $this->sortableOrder($right->child_order);

            return $leftOrder === $rightOrder
                ? (int) $left->getKey() <=> (int) $right->getKey()
                : $leftOrder <=> $rightOrder;
        })->values();
    }

    private function sortableOrder($order): int
    {
        $order = (int) $order;

        return $order > 0 ? $order : PHP_INT_MAX;
    }

    private function validateMarriageKinship(
        Collection $marriages,
        Collection $usersById,
        array $parentByChild,
        array &$errors
    ): void {
        foreach ($marriages as $marriage) {
            if ($marriage->spouse_id === null) {
                continue;
            }

            $marriageId = (int) $marriage->getKey();
            $memberId = (int) $marriage->member_id;
            $spouseId = (int) $marriage->spouse_id;
            /** @var User|null $member */
            $member = $usersById->get($memberId);
            /** @var User|null $spouse */
            $spouse = $usersById->get($spouseId);

            if (! $member || ! $spouse || $memberId === $spouseId) {
                continue;
            }

            $memberParent = $parentByChild[$memberId] ?? null;
            $spouseParent = $parentByChild[$spouseId] ?? null;
            if ($memberParent !== null && $memberParent === $spouseParent) {
                $errors[] = "Invalid marriage {$marriageId}: member and spouse are siblings.";
            }

            if (
                $this->isAncestorInGraph($memberId, $spouseId, $parentByChild)
                || $this->isAncestorInGraph($spouseId, $memberId, $parentByChild)
            ) {
                $errors[] = "Invalid marriage {$marriageId}: member and spouse are ancestor and descendant.";
            }

            if (
                (bool) $member->is_family_member
                && (bool) $spouse->is_family_member
                && (int) $member->level === 1
                && (int) $spouse->level === 1
            ) {
                $errors[] = "Invalid marriage {$marriageId}: two Bani roots cannot be spouses.";
            }

            if (
                (bool) $spouse->is_family_member
                && $marriage->verification_status !== 'verified'
            ) {
                $errors[] = "Internal-family marriage {$marriageId} must be curator-verified before repair.";
            }
        }
    }

    private function isAncestorInGraph(int $ancestorId, int $descendantId, array $parentByChild): bool
    {
        $visited = [];
        $current = $descendantId;

        while (isset($parentByChild[$current]) && ! isset($visited[$current])) {
            $visited[$current] = true;
            $current = (int) $parentByChild[$current];
            if ($current === $ancestorId) {
                return true;
            }
        }

        return false;
    }

    private function isTestingSource($source): bool
    {
        return in_array(strtolower(trim((string) $source)), ['test', 'testing', 'dummy'], true);
    }

    private function detectCycles(array $adjacency): array
    {
        $state = [];
        $stack = [];
        $cycles = [];

        $visit = function (int $node) use (&$visit, &$state, &$stack, &$cycles, $adjacency): void {
            $state[$node] = 1;
            $stack[] = $node;

            foreach (array_unique($adjacency[$node] ?? []) as $child) {
                $child = (int) $child;

                if (($state[$child] ?? 0) === 0) {
                    $visit($child);

                    continue;
                }

                if (($state[$child] ?? 0) === 1) {
                    $start = array_search($child, $stack, true);
                    $path = array_slice($stack, $start === false ? 0 : $start);
                    $path[] = $child;
                    $cycles[] = 'Cycle detected: '.implode(' -> ', $path).'.';
                }
            }

            array_pop($stack);
            $state[$node] = 2;
        };

        foreach (array_keys($adjacency) as $node) {
            if (($state[$node] ?? 0) === 0) {
                $visit((int) $node);
            }
        }

        return array_values(array_unique($cycles));
    }

    private function applyPlan(array $plan): void
    {
        $userPlan = $plan['users'];
        $relationPlan = $plan['relations'];
        $temporaryPrefix = '__family_tree_repair_'.str_replace('-', '', (string) Str::uuid()).'_';
        $currentUsers = User::query()
            ->whereKey(array_keys($userPlan))
            ->get()
            ->keyBy(fn (User $user) => (int) $user->getKey());

        foreach ($userPlan as $userId => $assignment) {
            $user = $currentUsers->get((int) $userId);
            if (
                $user instanceof User
                && (string) $user->family_tree_id !== $assignment['family_tree_id']
            ) {
                User::query()->whereKey($userId)->update([
                    'family_tree_id' => $temporaryPrefix.$userId,
                ]);
            }
        }

        foreach ($userPlan as $userId => $assignment) {
            $user = $currentUsers->get((int) $userId);
            if (! $user instanceof User) {
                continue;
            }

            $updates = collect([
                'family_tree_id' => $assignment['family_tree_id'],
                'level' => $assignment['level'],
                'parent_id' => $assignment['parent_id'],
                'parent_marriage_id' => $assignment['parent_marriage_id'],
                'child_order' => $assignment['child_order'],
            ])->filter(function ($value, string $field) use ($user): bool {
                return match ($field) {
                    'family_tree_id' => (string) $user->{$field} !== (string) $value,
                    default => $this->nullableInt($user->{$field}) !== $this->nullableInt($value),
                };
            })->all();

            if ($updates !== []) {
                User::query()->whereKey($userId)->update($updates);
            }
        }

        // Reindex marriage children in ascending target order. Since the plan
        // is built from rows sorted by their current unique order, every lower
        // target slot is free by the time it is assigned. Adoption-only rows
        // are handled separately and retain a NULL child_order.
        collect($relationPlan)
            ->map(fn (array $assignment, int $relationId) => [
                'relation_id' => $relationId,
                'child_order' => $assignment['child_order'],
            ])
            ->filter(fn (array $assignment) => $assignment['child_order'] !== null)
            ->sortBy('child_order')
            ->each(function (array $assignment): void {
                ParentChildRelation::query()
                    ->whereKey($assignment['relation_id'])
                    ->where(function ($query) use ($assignment) {
                        $query->whereNull('child_order')
                            ->orWhere('child_order', '!=', $assignment['child_order']);
                    })
                    ->update(['child_order' => $assignment['child_order']]);
            });

        collect($relationPlan)
            ->filter(fn (array $assignment) => $assignment['child_order'] === null)
            ->keys()
            ->each(function (int $relationId): void {
                ParentChildRelation::query()
                    ->whereKey($relationId)
                    ->whereNotNull('child_order')
                    ->update(['child_order' => null]);
            });
    }

    private function nullableInt($value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private function lineageOrderFromNits(mixed $parentNit, mixed $childNit): ?int
    {
        $parentNit = trim((string) $parentNit);
        $childNit = trim((string) $childNit);

        if (
            $parentNit === ''
            || preg_match('/^'.preg_quote($parentNit, '/').'\.([1-9][0-9]*)$/D', $childNit, $matches) !== 1
        ) {
            return null;
        }

        $order = filter_var($matches[1], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 4294967295],
        ]);

        return $order === false ? null : (int) $order;
    }

    private function relationshipTypeValue(mixed $value): ?string
    {
        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return strtolower(trim($value));
    }

    private function biologicalType(): string
    {
        return $this->relationshipTypeValue(ParentChildRelationshipType::BIOLOGICAL) ?? 'biological';
    }

    private function adoptedType(): string
    {
        return $this->relationshipTypeValue(ParentChildRelationshipType::ADOPTED) ?? 'adopted';
    }
}
