<?php

namespace App\Http\Controllers;

use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use App\Services\FamilyTreeRepairService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ParentChildRelationController extends Controller
{
    public function show(int $id)
    {
        $relation = ParentChildRelation::query()
            ->with('child')
            ->findOrFail($id);

        return response()->json([
            'data' => $this->relationResponse($relation),
        ]);
    }

    public function update(Request $request, int $id, FamilyTreeRepairService $repair)
    {
        $validated = $request->validate([
            'marriage_id' => ['required', 'integer', 'exists:marriages,marriage_id'],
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
            'child' => $child instanceof User ? $this->personResponse($child) : null,
        ];
    }

    private function personResponse(User $user): array
    {
        return [
            'user_id' => (int) $user->getKey(),
            'family_tree_id' => $user->family_tree_id,
            'nit' => $user->legacy_family_tree_id,
            'level' => $user->level === null ? null : (int) $user->level,
            'full_name' => $user->full_name,
            'address' => $user->address,
            'birth_year' => $user->birth_year,
            'avatar' => $user->avatar,
            'source' => $user->source,
            'source_page' => $user->source_page,
            'source_notes' => $user->source_notes,
            'verification_status' => $user->verification_status,
        ];
    }

    private function nullableInt($value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
