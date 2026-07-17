<?php

namespace App\Services;

use App\Models\ParentChildRelation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class FamilyAccessService
{
    /** @var array<int, int|null> */
    private array $rootIdCache = [];

    /** @var array<int, array<int>> */
    private array $descendantIdsCache = [];

    /**
     * A core family member may curate factual data for anyone in the same
     * explicit parent-child tree. Spouses use the credential of their core
     * family partner and therefore act as that member.
     *
     * @throws AuthorizationException
     */
    public function authorize(User $actor, User $target): void
    {
        if (! $this->canManage($actor, $target)) {
            throw new AuthorizationException(
                'Anda hanya dapat mengakses data anggota pada keluarga yang sama.'
            );
        }
    }

    public function canManage(User $actor, User $target): bool
    {
        if ((int) $actor->getKey() === (int) $target->getKey()) {
            return true;
        }

        $actorRootId = $this->rootId($actor);
        $targetRootId = $this->rootId($target);

        return $actorRootId !== null
            && $targetRootId !== null
            && $actorRootId === $targetRootId;
    }

    public function root(User $user): ?User
    {
        $rootId = $this->rootId($user);

        return $rootId === null ? null : User::find($rootId);
    }

    /**
     * Return every core member in the actor's connected parent-child tree.
     * Results are cached for the lifetime of this request-scoped service.
     *
     * @return array<int>
     */
    public function memberIds(User $actor): array
    {
        $rootId = $this->rootId($actor);

        return $rootId === null ? [] : $this->descendantIdsFrom($rootId);
    }

    /**
     * Return the authenticated member and all descendants below that member.
     *
     * @return array<int>
     */
    public function descendantIds(User $member): array
    {
        if (! $member->is_family_member) {
            return [];
        }

        return $this->descendantIdsFrom((int) $member->getKey());
    }

    public function rootId(User $user): ?int
    {
        $userId = (int) $user->getKey();
        if (array_key_exists($userId, $this->rootIdCache)) {
            return $this->rootIdCache[$userId];
        }

        if (! $user->is_family_member) {
            $this->rootIdCache[$userId] = null;

            return null;
        }

        $currentId = $userId;
        $visited = [];

        while (! isset($visited[$currentId])) {
            $visited[$currentId] = true;
            $parentId = ParentChildRelation::query()
                ->where('child_id', $currentId)
                ->value('parent_id');

            if ($parentId === null) {
                foreach (array_keys($visited) as $visitedId) {
                    $this->rootIdCache[(int) $visitedId] = $currentId;
                }

                return $currentId;
            }

            $currentId = (int) $parentId;
        }

        foreach (array_keys($visited) as $visitedId) {
            $this->rootIdCache[(int) $visitedId] = null;
        }

        return null;
    }

    /** @return array<int> */
    private function descendantIdsFrom(int $memberId): array
    {
        if (isset($this->descendantIdsCache[$memberId])) {
            return $this->descendantIdsCache[$memberId];
        }

        $visited = [$memberId => true];
        $frontier = [$memberId];

        while ($frontier !== []) {
            $children = ParentChildRelation::query()
                ->whereIn('parent_id', $frontier)
                ->pluck('child_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $frontier = [];

            foreach ($children as $childId) {
                if (! isset($visited[$childId])) {
                    $visited[$childId] = true;
                    $frontier[] = $childId;
                }
            }
        }

        return $this->descendantIdsCache[$memberId] = array_map(
            'intval',
            array_keys($visited)
        );
    }
}
