<?php

namespace App\Services;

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

    private function analyzeSnapshot(array $snapshot): array
    {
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
        $marriagesByMember = collect();
        $relationsByMarriage = collect();
        $memberIds = [];
        $spouseIds = [];
        $marriageOrderOwners = [];
        $marriagePairOwners = [];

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
                }

                $pairKey = min($memberId, $spouseId).':'.max($memberId, $spouseId);
                if (isset($marriagePairOwners[$pairKey])) {
                    $errors[] = "Duplicate or inverse marriage pair in {$marriagePairOwners[$pairKey]} and {$marriageId}.";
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
        }

        $childOwners = [];
        $validChildIds = [];
        $adjacency = [];
        $parentByChild = [];

        foreach ($relations as $relation) {
            $relationId = (int) $relation->getKey();
            $parentId = (int) $relation->parent_id;
            $childId = (int) $relation->child_id;
            $marriageId = $relation->marriage_id === null ? null : (int) $relation->marriage_id;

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

            if ($marriageId === null) {
                $errors[] = "Orphan relation {$relationId}: marriage_id is not assigned.";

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

            if (! $parentExists || ! $childExists) {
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

        foreach ($users as $user) {
            $userId = (int) $user->getKey();
            $alreadyStructuralMember = isset($memberIds[$userId]);

            if ($this->isTestingSource($user->source)) {
                $errors[] = "Testing user {$userId} is connected to the production graph.";
            }

            if ($user->parent_id !== null && ! isset($childOwners[$userId])) {
                $errors[] = "Orphan user {$userId}: legacy parent_id has no explicit parent-child relation.";
            }

            if ((bool) $user->is_family_member) {
                $memberIds[$userId] = true;
            }

            if ((bool) $user->is_family_member && isset($spouseIds[$userId]) && ! $alreadyStructuralMember) {
                $warnings[] = "User {$userId} is spouse-only but is_family_member is true.";
            }
        }

        [$userPlan, $relationPlan, $rootIds] = $this->buildPlan(
            $usersById,
            $marriagesByMember,
            $relationsByMarriage,
            $memberIds,
            $validChildIds,
            $errors
        );

        $this->detectPlannedIdCollisions($usersById, $userPlan, $errors);

        if (count($rootIds) > 1) {
            $warnings[] = sprintf('Multiple explicit roots detected: %d.', count($rootIds));
        }

        $renumberedRelations = 0;
        foreach ($relationPlan as $relationId => $assignment) {
            $relation = $relations->first(fn (ParentChildRelation $item) => (int) $item->getKey() === $relationId);
            if ($relation && (int) $relation->child_order !== $assignment['child_order']) {
                $renumberedRelations++;
            }
        }

        $idChanges = 0;
        $levelChanges = 0;
        $legacyCacheChanges = 0;
        foreach ($userPlan as $userId => $assignment) {
            /** @var User $user */
            $user = $usersById->get($userId);

            if ((string) $user->family_tree_id !== $assignment['family_tree_id']) {
                $idChanges++;
            }

            if ((int) $user->level !== $assignment['level']) {
                $levelChanges++;
            }

            if (
                $this->nullableInt($user->parent_id) !== $assignment['parent_id']
                || $this->nullableInt($user->parent_marriage_id) !== $assignment['parent_marriage_id']
                || $this->nullableInt($user->child_order) !== $assignment['child_order']
            ) {
                $legacyCacheChanges++;
            }
        }

        return [
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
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
            ],
            'plan' => [
                'users' => $userPlan,
                'relations' => $relationPlan,
            ],
            'applied' => false,
        ];
    }

    private function buildPlan(
        Collection $usersById,
        Collection $marriagesByMember,
        Collection $relationsByMarriage,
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
                    $relationPlan[$relationId] = ['child_order' => $childOrder];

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
                    ], $errors);
                    $queue[] = $childId;
                }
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

    private function detectPlannedIdCollisions(Collection $usersById, array $userPlan, array &$errors): void
    {
        $owners = [];

        foreach ($userPlan as $userId => $assignment) {
            $familyTreeId = $assignment['family_tree_id'];
            if (isset($owners[$familyTreeId]) && $owners[$familyTreeId] !== $userId) {
                $errors[] = "Generated family_tree_id collision: {$familyTreeId}.";
            } else {
                $owners[$familyTreeId] = $userId;
            }
        }

        foreach ($usersById as $userId => $user) {
            $familyTreeId = trim((string) $user->family_tree_id);

            if (
                $familyTreeId !== ''
                && ! isset($userPlan[$userId])
                && isset($owners[$familyTreeId])
                && $owners[$familyTreeId] !== $userId
            ) {
                $errors[] = "Generated family_tree_id {$familyTreeId} collides with unplanned user {$userId}.";
            }
        }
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

        foreach ($userPlan as $userId => $assignment) {
            User::query()->whereKey($userId)->update([
                'family_tree_id' => $temporaryPrefix.$userId,
            ]);
        }

        foreach ($userPlan as $userId => $assignment) {
            User::query()->whereKey($userId)->update([
                'family_tree_id' => $assignment['family_tree_id'],
                'level' => $assignment['level'],
                'parent_id' => $assignment['parent_id'],
                'parent_marriage_id' => $assignment['parent_marriage_id'],
                'child_order' => $assignment['child_order'],
            ]);
        }

        // child_order is NOT NULL on the normalized MySQL schema. Reindex in
        // ascending target order instead of temporarily assigning NULL. Since
        // the plan is built from rows sorted by their current unique order,
        // every lower target slot is free by the time it is assigned.
        collect($relationPlan)
            ->map(fn (array $assignment, int $relationId) => [
                'relation_id' => $relationId,
                'child_order' => $assignment['child_order'],
            ])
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
    }

    private function nullableInt($value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
