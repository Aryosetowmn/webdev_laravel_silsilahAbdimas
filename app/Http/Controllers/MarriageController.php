<?php

namespace App\Http\Controllers;

use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use App\Services\AvatarStorageService;
use App\Services\FamilyAccessService;
use App\Services\FamilyTreeIdService;
use App\Services\FamilyTreeRepairService;
use App\Support\PersonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarriageController extends Controller
{
    public function __construct(
        private readonly AvatarStorageService $avatars,
        private readonly FamilyAccessService $familyAccess,
        private readonly PersonResponse $people
    ) {}

    public function index(Request $request, int $memberId)
    {
        $member = User::findOrFail($memberId);
        $this->familyAccess->authorize($request->user(), $member);

        return response()->json([
            'message' => 'Daftar pernikahan anggota keluarga',
            'data' => $member->marriages()
                ->with(['member', 'spouse', 'childRelations.child'])
                ->get()
                ->map(fn (Marriage $marriage) => $this->marriageResponse($marriage))
                ->all(),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $marriage = Marriage::with(['member', 'spouse', 'childRelations.child'])->findOrFail($id);
        $this->familyAccess->authorize($request->user(), $marriage->member);

        return response()->json([
            'message' => 'Detail pernikahan',
            'data' => $this->marriageResponse($marriage),
        ]);
    }

    public function store(Request $request, int $memberId, FamilyTreeIdService $idService)
    {
        $member = User::findOrFail($memberId);
        $this->familyAccess->authorize($request->user(), $member);

        $validated = $request->validate([
            'member_id' => ['missing'],
            'person_user_id' => ['missing'],
            'primary_child_id' => ['missing'],
            'user_id' => ['missing'],
            'actor_id' => ['missing'],
            'authenticated_member_id' => ['missing'],
            'spouse_id' => ['nullable', 'integer'],
            'spouse_user_id' => ['missing'],
            'related_user_id' => ['missing'],
            'spouse_unknown' => ['sometimes', 'boolean'],
            'spouse' => ['nullable', 'array'],
            'spouse.full_name' => ['nullable', 'string', 'max:255'],
            'spouse.address' => ['nullable', 'string', 'max:255'],
            'spouse.birth_year' => ['nullable', 'digits:4'],
            'spouse.nit' => ['missing'],
            'spouse.family_tree_id' => ['missing'],
            'spouse.level' => ['missing'],
            'spouse.avatar' => ['missing'],
            'spouse.remove_avatar' => ['missing'],
        ]);

        $spouseId = array_key_exists('spouse_id', $validated) && $validated['spouse_id'] !== null
            ? (int) $validated['spouse_id']
            : null;
        $spouseData = $validated['spouse'] ?? [];
        $spouseUnknown = (bool) ($validated['spouse_unknown'] ?? false);
        $hasInlineSpouse = ! empty($spouseData['full_name']);

        if ($spouseId === null && ! $hasInlineSpouse && ! $spouseUnknown) {
            throw ValidationException::withMessages([
                'spouse' => 'Pilih spouse_id, isi data spouse, atau tandai spouse_unknown.',
            ]);
        }
        if (($spouseId !== null ? 1 : 0) + ($hasInlineSpouse ? 1 : 0) + ($spouseUnknown ? 1 : 0) > 1) {
            throw ValidationException::withMessages([
                'spouse' => 'Gunakan tepat satu sumber pasangan: spouse_id, objek spouse, atau spouse_unknown.',
            ]);
        }
        if ($spouseId !== null && (int) $spouseId === $memberId) {
            throw ValidationException::withMessages(['spouse_id' => 'Anggota tidak dapat menikah dengan dirinya sendiri.']);
        }

        $marriage = DB::transaction(function () use (
            $memberId,
            $spouseId,
            $spouseData,
            $spouseUnknown,
            $idService
        ) {
            $member = User::query()->lockForUpdate()->findOrFail($memberId);
            if (! $member->is_family_member || $member->family_tree_id === null || $member->level === null) {
                throw ValidationException::withMessages([
                    'member_id' => 'Pernikahan harus dimiliki anggota keluarga yang sudah mempunyai ID dan level.',
                ]);
            }

            $order = (int) Marriage::where('member_id', $member->user_id)->max('marriage_order') + 1;
            $spouse = null;

            if ($spouseId !== null) {
                $spouse = User::query()->lockForUpdate()->find((int) $spouseId);
                if (! $spouse) {
                    throw ValidationException::withMessages([
                        'spouse_id' => 'Data pasangan eksternal tidak tersedia untuk ditautkan.',
                    ]);
                }
                $this->assertEligibleSpouse($member, $spouse);

                if (! $spouse->is_family_member) {
                    $spouse->update([
                        'family_tree_id' => $idService->spouseId($member, $order),
                        'level' => $member->level,
                    ]);
                }
            } elseif (! $spouseUnknown) {
                $spouse = User::create([
                    'family_tree_id' => $idService->spouseId($member, $order),
                    'level' => $member->level,
                    'is_family_member' => false,
                    'full_name' => $spouseData['full_name'],
                    'address' => $spouseData['address'] ?? null,
                    'birth_year' => $spouseData['birth_year'] ?? null,
                    'source' => 'user_input',
                    'verification_status' => 'unverified',
                ]);
            }

            return Marriage::create([
                'member_id' => $member->user_id,
                'spouse_id' => $spouse?->user_id,
                'marriage_order' => $order,
                'source' => 'user_input',
                'verification_status' => 'unverified',
            ]);
        });

        return response()->json([
            'message' => 'Pernikahan berhasil ditambahkan',
            'data' => $this->marriageResponse(
                $marriage->load(['member', 'spouse', 'childRelations.child'])
            ),
        ], 201);
    }

    public function update(Request $request, int $id, FamilyTreeIdService $idService)
    {
        $authorizationMarriage = Marriage::with('member')->findOrFail($id);
        $this->familyAccess->authorize($request->user(), $authorizationMarriage->member);

        $validated = $request->validate([
            'spouse_id' => ['nullable', 'integer'],
            'spouse' => ['nullable', 'array'],
            'spouse.full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'spouse.address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'spouse.birth_year' => ['sometimes', 'nullable', 'digits:4'],
            'spouse.avatar' => ['missing'],
            'spouse.remove_avatar' => ['missing'],
            'member_id' => ['missing'],
            'person_user_id' => ['missing'],
            'primary_child_id' => ['missing'],
            'spouse_user_id' => ['missing'],
            'related_user_id' => ['missing'],
            'user_id' => ['missing'],
            'actor_id' => ['missing'],
            'authenticated_member_id' => ['missing'],
            'marriage_order' => ['missing'],
        ]);

        $hasSpouseId = array_key_exists('spouse_id', $validated) && $validated['spouse_id'] !== null;
        $hasSpouseData = array_key_exists('spouse', $validated);
        if (($hasSpouseId ? 1 : 0) + ($hasSpouseData ? 1 : 0) !== 1) {
            throw ValidationException::withMessages([
                'spouse' => 'Kirim tepat satu: spouse_id atau objek spouse.',
            ]);
        }

        $marriage = DB::transaction(function () use ($id, $idService, $validated, $hasSpouseId) {
            $marriage = Marriage::query()->lockForUpdate()->findOrFail($id);
            $member = User::query()->lockForUpdate()->findOrFail($marriage->member_id);
            $currentSpouse = $marriage->spouse_id === null
                ? null
                : User::query()->lockForUpdate()->findOrFail($marriage->spouse_id);

            if ($hasSpouseId) {
                $candidate = User::query()->lockForUpdate()->find((int) $validated['spouse_id']);
                if (! $candidate) {
                    throw ValidationException::withMessages([
                        'spouse_id' => 'Data pasangan eksternal tidak tersedia untuk ditautkan.',
                    ]);
                }
                if ($currentSpouse && $currentSpouse->user_id !== $candidate->user_id) {
                    throw ValidationException::withMessages([
                        'spouse_id' => 'Pasangan yang sudah terhubung tidak dapat diganti langsung. Hapus pernikahan kosong atau lakukan kurasi relasi.',
                    ]);
                }

                $this->assertEligibleSpouse($member, $candidate, $marriage->marriage_id);
                $candidate->update([
                    'family_tree_id' => $idService->spouseId($member, $marriage->marriage_order),
                    'level' => $member->level,
                ]);
                if ($marriage->spouse_id === null) {
                    $marriage->update([
                        'spouse_id' => $candidate->user_id,
                        'source' => 'user_input',
                        'verification_status' => 'unverified',
                    ]);
                }
            } else {
                $spouseData = $validated['spouse'] ?? [];
                if ($currentSpouse) {
                    if ($currentSpouse->is_family_member) {
                        throw ValidationException::withMessages([
                            'spouse' => 'Profil pasangan anggota inti harus diperbarui melalui endpoint anggota keluarga.',
                        ]);
                    }
                    if ($spouseData === []) {
                        throw ValidationException::withMessages(['spouse' => 'Isi minimal satu data pasangan.']);
                    }

                    $currentSpouse->update(array_merge($spouseData, [
                        'source' => 'user_input',
                        'verification_status' => 'unverified',
                    ]));
                } else {
                    if (empty($spouseData['full_name'])) {
                        throw ValidationException::withMessages([
                            'spouse.full_name' => 'Nama pasangan wajib diisi untuk melengkapi pasangan yang belum diketahui.',
                        ]);
                    }

                    $spouse = User::create([
                        'family_tree_id' => $idService->spouseId($member, $marriage->marriage_order),
                        'level' => $member->level,
                        'is_family_member' => false,
                        'full_name' => $spouseData['full_name'],
                        'address' => $spouseData['address'] ?? null,
                        'birth_year' => $spouseData['birth_year'] ?? null,
                        'source' => 'user_input',
                        'verification_status' => 'unverified',
                    ]);
                    $marriage->update([
                        'spouse_id' => $spouse->user_id,
                        'source' => 'user_input',
                        'verification_status' => 'unverified',
                    ]);
                }
            }

            return $marriage->fresh(['member', 'spouse', 'childRelations.child']);
        });

        return response()->json([
            'message' => 'Data pernikahan berhasil diperbarui',
            'data' => $this->marriageResponse($marriage),
        ]);
    }

    public function destroy(Request $request, int $id, FamilyTreeRepairService $repair)
    {
        $authorizationMarriage = Marriage::with('member')->findOrFail($id);
        $this->familyAccess->authorize($request->user(), $authorizationMarriage->member);

        $result = DB::transaction(function () use ($id, $repair) {
            $marriage = Marriage::query()->lockForUpdate()->findOrFail($id);
            if (ParentChildRelation::where('marriage_id', $marriage->marriage_id)->exists()) {
                return ['deleted' => false];
            }

            $memberId = (int) $marriage->member_id;
            $spouse = $marriage->spouse_id === null
                ? null
                : User::query()->lockForUpdate()->find($marriage->spouse_id);
            $avatar = null;
            $marriage->delete();
            if ($spouse && ! $spouse->is_family_member && ! $this->personIsStructurallyReferenced($spouse)) {
                $avatar = $spouse->avatar;
                $spouse->tokens()->delete();
                $spouse->delete();
            }

            $this->compactMarriageOrders($memberId);
            $report = $repair->apply();
            if ($report['errors'] !== []) {
                throw ValidationException::withMessages([
                    'family_tree' => 'Penghapusan dibatalkan karena graph tidak dapat dinormalisasi: '.implode(' ', $report['errors']),
                ]);
            }

            return ['deleted' => true, 'avatar' => $avatar];
        });

        if (! $result['deleted']) {
            return response()->json(['message' => 'Pernikahan masih memiliki data anak'], 409);
        }

        if ($result['avatar']) {
            $this->avatars->delete($result['avatar']);
        }

        return response()->json(['message' => 'Pernikahan berhasil dihapus']);
    }

    private function assertEligibleSpouse(User $member, User $spouse, ?int $ignoreMarriageId = null): void
    {
        if ($spouse->is_family_member || $spouse->legacy_family_tree_id !== null) {
            throw ValidationException::withMessages([
                'spouse_id' => 'Hanya record pasangan eksternal tanpa NIT yang dapat ditautkan.',
            ]);
        }
        if ($member->user_id === $spouse->user_id) {
            throw ValidationException::withMessages(['spouse_id' => 'Anggota tidak dapat menikah dengan dirinya sendiri.']);
        }
        if ($this->areSiblings($member->user_id, $spouse->user_id)) {
            throw ValidationException::withMessages(['spouse_id' => 'Saudara kandung tidak dapat dicatat sebagai pasangan.']);
        }
        if ($this->areAncestorAndDescendant($member->user_id, $spouse->user_id)) {
            throw ValidationException::withMessages([
                'spouse_id' => 'Relasi leluhur dan keturunan tidak dapat dicatat sebagai pasangan.',
            ]);
        }

        $hasCoreStructure = Marriage::where('member_id', $spouse->user_id)->exists()
            || ParentChildRelation::where('parent_id', $spouse->user_id)->exists()
            || ParentChildRelation::where('child_id', $spouse->user_id)->exists();
        if ($hasCoreStructure) {
            throw ValidationException::withMessages([
                'spouse_id' => 'Record pasangan sudah mempunyai relasi struktur keluarga lain.',
            ]);
        }

        $duplicate = Marriage::query()
            ->when($ignoreMarriageId !== null, fn ($query) => $query->whereKeyNot($ignoreMarriageId))
            ->where(function ($query) use ($member, $spouse) {
                $query->where(function ($query) use ($member, $spouse) {
                    $query->where('member_id', $member->user_id)->where('spouse_id', $spouse->user_id);
                })->orWhere(function ($query) use ($member, $spouse) {
                    $query->where('member_id', $spouse->user_id)->where('spouse_id', $member->user_id);
                });
            })
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['spouse_id' => 'Pernikahan tersebut sudah tercatat.']);
        }

        $alreadyUsed = Marriage::query()
            ->where('spouse_id', $spouse->user_id)
            ->when($ignoreMarriageId !== null, fn ($query) => $query->whereKeyNot($ignoreMarriageId))
            ->exists();
        if ($alreadyUsed) {
            throw ValidationException::withMessages([
                'spouse_id' => 'Data spouse tersebut sudah dipakai oleh pernikahan lain.',
            ]);
        }
    }

    private function compactMarriageOrders(int $memberId): void
    {
        Marriage::query()
            ->where('member_id', $memberId)
            ->lockForUpdate()
            ->orderBy('marriage_order')
            ->orderBy('marriage_id')
            ->get()
            ->values()
            ->each(function (Marriage $marriage, int $index): void {
                $expectedOrder = $index + 1;
                if ((int) $marriage->marriage_order !== $expectedOrder) {
                    $marriage->update(['marriage_order' => $expectedOrder]);
                }
            });
    }

    private function personIsStructurallyReferenced(User $person): bool
    {
        return Marriage::where('spouse_id', $person->user_id)->exists()
            || Marriage::where('member_id', $person->user_id)->exists()
            || ParentChildRelation::where('parent_id', $person->user_id)->exists()
            || ParentChildRelation::where('child_id', $person->user_id)->exists();
    }

    private function marriageResponse(Marriage $marriage): array
    {
        $marriage->loadMissing(['member', 'spouse', 'childRelations.child']);

        return [
            'marriage_id' => $marriage->marriage_id,
            'member_id' => $marriage->member_id,
            'marriage_order' => $marriage->marriage_order,
            'member' => $this->people->present($marriage->member),
            'spouse' => $this->people->presentNullable($marriage->spouse),
            'children' => $marriage->childRelations
                ->map(fn (ParentChildRelation $relation) => array_merge(
                    $this->people->present($relation->child),
                    [
                        'relation_id' => $relation->id,
                        'child_order' => $relation->child_order,
                    ]
                ))
                ->all(),
            'source' => $marriage->source,
            'source_page' => $marriage->source_page,
            'verification_status' => $marriage->verification_status,
        ];
    }

    private function areSiblings(int $firstUserId, int $secondUserId): bool
    {
        $firstParent = ParentChildRelation::where('child_id', $firstUserId)->value('parent_id');
        $secondParent = ParentChildRelation::where('child_id', $secondUserId)->value('parent_id');

        return $firstParent !== null && (int) $firstParent === (int) $secondParent;
    }

    private function areAncestorAndDescendant(int $firstUserId, int $secondUserId): bool
    {
        return $this->isAncestorOf($firstUserId, $secondUserId)
            || $this->isAncestorOf($secondUserId, $firstUserId);
    }

    private function isAncestorOf(int $ancestorId, int $descendantId): bool
    {
        $visited = [];
        $current = $descendantId;

        while (! isset($visited[$current])) {
            $visited[$current] = true;
            $parentId = ParentChildRelation::where('child_id', $current)->value('parent_id');
            if ($parentId === null) {
                return false;
            }
            if ((int) $parentId === $ancestorId) {
                return true;
            }
            $current = (int) $parentId;
        }

        return false;
    }
}
