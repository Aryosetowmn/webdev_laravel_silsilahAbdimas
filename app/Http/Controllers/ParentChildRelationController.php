<?php

namespace App\Http\Controllers;

use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use App\Services\FamilyAccessService;
use App\Services\FamilyTreeRepairService;
use App\Support\PersonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ParentChildRelationController extends Controller
{
    public function __construct(
        private readonly FamilyAccessService $familyAccess,
        private readonly PersonResponse $people
    ) {}

    public function show(Request $request, int $id)
    {
        $relation = ParentChildRelation::query()
            ->with(['parent', 'child'])
            ->findOrFail($id);
        $this->familyAccess->authorize($request->user(), $relation->parent);

        return response()->json([
            'data' => $this->relationResponse($relation),
        ]);
    }

    public function update(
        Request $request,
        int $id,
        FamilyTreeRepairService $repair
    ) {
        $authorizationRelation = ParentChildRelation::query()
            ->with('parent')
            ->findOrFail($id);
        $this->familyAccess->authorize($request->user(), $authorizationRelation->parent);

        $validated = $request->validate([
            'marriage_id' => ['required', 'integer'],
            'parent_id' => ['missing'],
            'child_id' => ['missing'],
            'child_order' => ['missing'],
            'user_id' => ['missing'],
            'actor_id' => ['missing'],
            'authenticated_member_id' => ['missing'],
        ]);
        $targetMarriageId = (int) $validated['marriage_id'];

        $relation = DB::transaction(function () use ($id, $targetMarriageId, $repair) {
            $snapshot = ParentChildRelation::query()->findOrFail($id);
            $parentId = (int) $snapshot->parent_id;
            $sourceMarriageId = $snapshot->marriage_id === null
                ? null
                : (int) $snapshot->marriage_id;

            User::query()->lockForUpdate()->findOrFail($parentId);

            $marriageIds = array_values(array_unique(array_filter(
                [$sourceMarriageId, $targetMarriageId],
                fn ($marriageId) => $marriageId !== null
            )));
            $marriages = Marriage::query()
                ->whereIn('marriage_id', $marriageIds)
                ->orderBy('marriage_id')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (Marriage $marriage) => (int) $marriage->getKey());

            $relation = ParentChildRelation::query()
                ->lockForUpdate()
                ->findOrFail($id);

            if (
                (int) $relation->parent_id !== $parentId
                || $this->nullableInt($relation->marriage_id) !== $sourceMarriageId
            ) {
                throw ValidationException::withMessages([
                    'relation' => 'Relasi berubah saat diproses. Muat ulang data lalu coba kembali.',
                ]);
            }

            /** @var Marriage|null $targetMarriage */
            $targetMarriage = $marriages->get($targetMarriageId);
            if (! $targetMarriage || (int) $targetMarriage->member_id !== $parentId) {
                throw ValidationException::withMessages([
                    'marriage_id' => 'Pernikahan tujuan harus dimiliki oleh parent yang sama.',
                ]);
            }

            if ($sourceMarriageId === $targetMarriageId) {
                return $relation->load('child');
            }

            $maximumOrder = (int) ParentChildRelation::query()
                ->where('marriage_id', $targetMarriageId)
                ->lockForUpdate()
                ->max('child_order');

            if ($maximumOrder >= 65535) {
                throw ValidationException::withMessages([
                    'marriage_id' => 'Pernikahan tujuan sudah mencapai batas urutan anak.',
                ]);
            }

            $childOrder = $maximumOrder + 1;
            $child = User::query()->lockForUpdate()->findOrFail((int) $relation->child_id);

            $relation->update([
                'marriage_id' => $targetMarriageId,
                'child_order' => $childOrder,
                'verification_status' => 'unverified',
            ]);
            $child->update([
                'parent_marriage_id' => $targetMarriageId,
                'child_order' => $childOrder,
                'verification_status' => 'unverified',
            ]);

            $report = $repair->apply();
            if ($report['errors'] !== []) {
                throw ValidationException::withMessages([
                    'family_tree' => $report['errors'],
                ]);
            }

            return $relation->fresh()->load('child');
        }, 3);

        return response()->json([
            'message' => 'Relasi anak berhasil diperbarui',
            'data' => $this->relationResponse($relation),
        ]);
    }

    private function relationResponse(ParentChildRelation $relation): array
    {
        $child = $relation->child;

        return [
            'relation_id' => (int) $relation->getKey(),
            'parent_id' => (int) $relation->parent_id,
            'child_id' => (int) $relation->child_id,
            'marriage_id' => $this->nullableInt($relation->marriage_id),
            'child_order' => $this->nullableInt($relation->child_order),
            'child' => $child instanceof User ? $this->people->present($child) : null,
        ];
    }

    private function nullableInt($value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
