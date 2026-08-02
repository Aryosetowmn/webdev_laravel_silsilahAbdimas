<?php

namespace App\Services;

use App\Enums\MarriageRole;
use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use App\Support\PersonResponse;
use Illuminate\Support\Collection;

class FamilyTreeBuilder
{
    private Collection $people;

    private Collection $marriagesByMember;

    private Collection $relationsByMarriage;

    private Collection $adoptedRelationsByMember;

    public function __construct(private readonly PersonResponse $presenter) {}

    public function build(User $root): array
    {
        $this->people = collect([(int) $root->getKey() => $root]);
        $this->marriagesByMember = collect();
        $this->relationsByMarriage = collect();
        $this->adoptedRelationsByMember = collect();

        $this->loadReachableGraph($root);

        return $this->serializePerson($root, []);
    }

    public function countMembers(User $root): int
    {
        $memberIds = [];
        $this->collectMemberIds($this->build($root), $memberIds);

        return count($memberIds);
    }

    private function loadReachableGraph(User $root): void
    {
        $pending = [(int) $root->getKey()];
        $loadedMembers = [];

        while ($pending !== []) {
            $memberIds = array_values(array_filter(
                array_unique($pending),
                fn (int $id) => ! isset($loadedMembers[$id])
            ));
            $pending = [];

            if ($memberIds === []) {
                continue;
            }

            foreach ($memberIds as $memberId) {
                $loadedMembers[$memberId] = true;
            }

            $marriages = Marriage::query()
                ->involvingUsers($memberIds)
                ->orderBy('member_id')
                ->orderBy('marriage_order')
                ->orderBy('marriage_id')
                ->get();

            foreach ($marriages as $marriage) {
                $this->rememberMarriageFor((int) $marriage->member_id, $marriage);

                if ($marriage->spouse_id !== null) {
                    $this->rememberMarriageFor((int) $marriage->spouse_id, $marriage);
                }
            }

            $marriageIds = $marriages
                ->map(fn (Marriage $marriage) => (int) $marriage->getKey())
                ->all();
            $marriageRelations = $marriageIds === []
                ? collect()
                : ParentChildRelation::query()
                    ->whereIn('marriage_id', $marriageIds)
                    ->orderBy('marriage_id')
                    ->orderBy('child_order')
                    ->orderBy('lineage_order')
                    ->orderBy('id')
                    ->get();
            $adoptedRelations = ParentChildRelation::query()
                ->whereIn('parent_id', $memberIds)
                ->whereNull('marriage_id')
                ->where('relationship_type', 'adopted')
                ->orderBy('parent_id')
                ->orderBy('lineage_order')
                ->orderBy('id')
                ->get();

            foreach ($marriageRelations as $relation) {
                $marriageId = (int) $relation->marriage_id;
                $group = $this->relationsByMarriage->get($marriageId, collect());
                $group->put((int) $relation->getKey(), $relation);
                $this->relationsByMarriage->put($marriageId, $group);
            }

            foreach ($adoptedRelations as $relation) {
                $memberId = (int) $relation->parent_id;
                $group = $this->adoptedRelationsByMember->get($memberId, collect());
                $group->put((int) $relation->getKey(), $relation);
                $this->adoptedRelationsByMember->put($memberId, $group);
            }

            $relations = $marriageRelations->concat($adoptedRelations);

            $referencedUserIds = $marriages
                ->pluck('member_id')
                ->merge($marriages->pluck('spouse_id'))
                ->merge($relations->pluck('child_id'))
                ->filter(fn ($id) => $id !== null)
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            if ($referencedUserIds->isNotEmpty()) {
                $users = User::query()->whereKey($referencedUserIds->all())->get();

                foreach ($users as $user) {
                    $userId = (int) $user->getKey();
                    $this->people->put($userId, $user);
                }
            }

            foreach ($relations as $relation) {
                $childId = (int) $relation->child_id;

                if ($this->people->has($childId) && ! isset($loadedMembers[$childId])) {
                    $pending[] = $childId;
                }
            }
        }
    }

    private function serializePerson(
        User $person,
        array $path,
        ?ParentChildRelation $parentRelation = null
    ): array {
        $personId = (int) $person->getKey();
        $projection = $this->personFields($person, $parentRelation);

        if (isset($path[$personId])) {
            return $projection + [
                'marriages' => [],
                'adopted_children' => [],
            ];
        }

        $path[$personId] = true;
        $marriages = $this->marriagesByMember
            ->get($personId, collect())
            ->sortBy([
                ['marriage_order', 'asc'],
                ['marriage_id', 'asc'],
            ]);

        $adoptedRelations = $this->adoptedRelationsByMember
            ->get($personId, collect())
            ->sortBy([
                ['lineage_order', 'asc'],
                ['id', 'asc'],
            ]);

        return $projection + [
            'marriages' => $marriages
                ->map(function (Marriage $marriage) use ($personId, $path) {
                    $marriageId = (int) $marriage->getKey();
                    $marriageOrder = (int) $marriage->marriage_order;
                    $spouseId = $marriage->otherParticipantIdFor($personId);
                    $spouse = $spouseId === null
                        ? null
                        : $this->people->get($spouseId);
                    $roleFields = $this->marriageRoleFields(
                        $marriage,
                        $personId,
                        $spouseId
                    );
                    $relations = $this->relationsByMarriage
                        ->get($marriageId, collect())
                        ->sortBy([
                            ['child_order', 'asc'],
                            ['lineage_order', 'asc'],
                            ['id', 'asc'],
                        ]);

                    return [
                        'marriage_id' => $marriageId,
                        'marriage_order' => $marriageOrder,
                        'status' => $marriage->status?->value ?? (is_string($marriage->status) ? $marriage->status : 'married'),
                        'member_role' => $roleFields['member_role'],
                        'spouse_role' => $roleFields['spouse_role'],
                        'is_role_classified' => $roleFields['is_role_classified'],
                        'family_head_position' => $roleFields['family_head_position'],
                        'family_head_user_id' => $roleFields['family_head_user_id'],
                        'spouse' => $spouse instanceof User
                            ? $this->spouseFields($spouse)
                            : null,
                        'children' => $relations
                            ->map(function (ParentChildRelation $relation) use ($path) {
                                $child = $this->people->get((int) $relation->child_id);

                                return $child instanceof User
                                    ? $this->serializePerson($child, $path, $relation)
                                    : null;
                            })
                            ->filter()
                            ->values()
                            ->all(),
                    ];
                })
                ->values()
                ->all(),
            'adopted_children' => $adoptedRelations
                ->map(function (ParentChildRelation $relation) use ($path) {
                    $child = $this->people->get((int) $relation->child_id);

                    return $child instanceof User
                        ? $this->serializePerson($child, $path, $relation)
                        : null;
                })
                ->filter()
                ->values()
                ->all(),
        ];
    }

    private function personFields(
        User $person,
        ?ParentChildRelation $parentRelation = null
    ): array {
        $personFields = $this->presenter->identity($person);

        return $parentRelation instanceof ParentChildRelation
            ? $this->presenter->relationFields($parentRelation) + $personFields
            : $personFields;
    }

    private function spouseFields(User $spouse): array
    {
        return $this->presenter->identity($spouse);
    }

    private function rememberMarriageFor(int $personId, Marriage $marriage): void
    {
        $group = $this->marriagesByMember->get($personId, collect());
        $group->put((int) $marriage->getKey(), $marriage);
        $this->marriagesByMember->put($personId, $group);
    }

    private function marriageRoleFields(
        Marriage $marriage,
        int $personId,
        ?int $spouseId
    ): array {
        if (! $marriage->hasComplementaryRoles()) {
            return [
                'member_role' => null,
                'spouse_role' => null,
                'is_role_classified' => false,
                'family_head_position' => null,
                'family_head_user_id' => null,
            ];
        }

        $isCanonicalPerspective = (int) $marriage->member_id === $personId;
        $memberRole = $isCanonicalPerspective
            ? $marriage->member_role
            : $marriage->spouse_role;
        $spouseRole = $isCanonicalPerspective
            ? $marriage->spouse_role
            : $marriage->member_role;
        $familyHeadPosition = $memberRole === MarriageRole::HUSBAND
            ? 'member'
            : 'spouse';
        $familyHeadUserId = $familyHeadPosition === 'member'
            ? $personId
            : $spouseId;

        return [
            'member_role' => $memberRole?->value,
            'spouse_role' => $spouseRole?->value,
            'is_role_classified' => true,
            'family_head_position' => $familyHeadPosition,
            'family_head_user_id' => $familyHeadUserId,
        ];
    }

    /** @param  array<int, true>  $memberIds */
    private function collectMemberIds(array $person, array &$memberIds): void
    {
        if (isset($person['user_id'])) {
            $memberIds[(int) $person['user_id']] = true;
        }

        foreach ($person['marriages'] ?? [] as $marriage) {
            foreach ($marriage['children'] ?? [] as $child) {
                $this->collectMemberIds($child, $memberIds);
            }
        }

        foreach ($person['adopted_children'] ?? [] as $child) {
            $this->collectMemberIds($child, $memberIds);
        }
    }
}
