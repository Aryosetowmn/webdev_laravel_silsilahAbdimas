<?php

namespace App\Services;

use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use Illuminate\Support\Collection;

class FamilyTreeBuilder
{
    private Collection $people;

    private Collection $marriagesByMember;

    private Collection $relationsByMarriage;

    public function __construct(private readonly FamilyTreeIdService $ids) {}

    public function build(User $root): array
    {
        $this->people = collect([(int) $root->getKey() => $root]);
        $this->marriagesByMember = collect();
        $this->relationsByMarriage = collect();

        $this->loadReachableGraph($root);

        return $this->serializePerson($root, []);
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
                ->whereIn('member_id', $memberIds)
                ->orderBy('member_id')
                ->orderBy('marriage_order')
                ->orderBy('marriage_id')
                ->get();

            foreach ($marriages as $marriage) {
                $memberId = (int) $marriage->member_id;
                $group = $this->marriagesByMember->get($memberId, collect());
                $group->push($marriage);
                $this->marriagesByMember->put($memberId, $group);
            }

            $marriageIds = $marriages
                ->map(fn (Marriage $marriage) => (int) $marriage->getKey())
                ->all();

            $relations = $marriageIds === []
                ? collect()
                : ParentChildRelation::query()
                    ->whereIn('marriage_id', $marriageIds)
                    ->whereIn('parent_id', $memberIds)
                    ->orderBy('marriage_id')
                    ->orderBy('child_order')
                    ->orderBy('id')
                    ->get();

            foreach ($relations as $relation) {
                $marriageId = (int) $relation->marriage_id;
                $group = $this->relationsByMarriage->get($marriageId, collect());
                $group->push($relation);
                $this->relationsByMarriage->put($marriageId, $group);
            }

            $referencedUserIds = $marriages
                ->pluck('spouse_id')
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

    private function serializePerson(User $person, array $path, ?int $childOrder = null): array
    {
        $personId = (int) $person->getKey();
        $projection = $this->personFields($person, $childOrder);

        if (isset($path[$personId])) {
            return $projection + ['marriages' => []];
        }

        $path[$personId] = true;
        $marriages = $this->marriagesByMember->get($personId, collect());

        return $projection + [
            'marriages' => $marriages
                ->map(function (Marriage $marriage) use ($person, $personId, $path) {
                    $marriageId = (int) $marriage->getKey();
                    $marriageOrder = (int) $marriage->marriage_order;
                    $spouse = $this->people->get((int) $marriage->spouse_id);
                    $relations = $this->relationsByMarriage
                        ->get($marriageId, collect())
                        ->filter(fn (ParentChildRelation $relation) => (int) $relation->parent_id === $personId);

                    return [
                        'marriage_id' => $marriageId,
                        'marriage_order' => $marriageOrder,
                        'spouse' => $spouse instanceof User
                            ? $this->spouseFields($spouse, $person, $marriageOrder)
                            : null,
                        'children' => $relations
                            ->map(function (ParentChildRelation $relation) use ($path) {
                                $child = $this->people->get((int) $relation->child_id);

                                return $child instanceof User
                                    ? $this->serializePerson($child, $path, (int) $relation->child_order)
                                    : null;
                            })
                            ->filter()
                            ->values()
                            ->all(),
                    ];
                })
                ->values()
                ->all(),
        ];
    }

    private function personFields(User $person, ?int $childOrder = null): array
    {
        $fields = [
            'user_id' => (int) $person->getKey(),
            'family_tree_id' => $person->family_tree_id,
            'level' => $person->level === null ? null : (int) $person->level,
        ];

        if ($childOrder !== null) {
            $fields['child_order'] = $childOrder;
        }

        return $fields + [
            'full_name' => $person->full_name,
            'address' => $person->address,
            'birth_year' => $person->birth_year,
            'avatar' => $person->avatar,
            'avatar_url' => $person->avatar_url,
        ];
    }

    private function spouseFields(User $spouse, User $member, int $marriageOrder): array
    {
        return [
            'user_id' => (int) $spouse->getKey(),
            'family_tree_id' => $this->ids->spouseId($member, $marriageOrder),
            'level' => $member->level === null ? null : (int) $member->level,
            'full_name' => $spouse->full_name,
            'address' => $spouse->address,
            'birth_year' => $spouse->birth_year,
            'avatar' => $spouse->avatar,
            'avatar_url' => $spouse->avatar_url,
        ];
    }
}
