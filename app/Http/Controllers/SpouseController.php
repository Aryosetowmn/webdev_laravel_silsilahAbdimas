<?php

namespace App\Http\Controllers;

use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use App\Services\FamilyTreeIdService;
use App\Services\FamilyTreeRepairService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SpouseController extends Controller
{
    public function index(int $userId)
    {
        $user = User::findOrFail($userId);

        return response()->json([
            'message' => 'Daftar pernikahan anggota keluarga',
            'data' => $user->marriages()
                ->with(['spouse', 'childRelations.child'])
                ->get()
                ->map(fn (Marriage $marriage) => $this->marriageResponse($marriage))
                ->all(),
        ]);
    }

    public function show(int $id)
    {
        $marriage = Marriage::with(['member', 'spouse', 'childRelations.child'])->findOrFail($id);

        return response()->json([
            'message' => 'Detail pernikahan',
            'data' => $this->marriageResponse($marriage),
        ]);
    }

    public function store(Request $request, FamilyTreeIdService $idService)
    {
        $validated = $request->validate([
            'member_id' => ['nullable', 'required_without_all:person_user_id,primary_child_id', 'integer', 'exists:users,user_id'],
            'person_user_id' => ['nullable', 'required_without_all:member_id,primary_child_id', 'integer', 'exists:users,user_id'],
            'primary_child_id' => ['nullable', 'required_without_all:member_id,person_user_id', 'integer', 'exists:users,user_id'],
            'spouse_id' => ['nullable', 'integer', 'exists:users,user_id'],
            'spouse_user_id' => ['nullable', 'integer', 'exists:users,user_id'],
            'related_user_id' => ['nullable', 'integer', 'exists:users,user_id'],
            'spouse_unknown' => ['sometimes', 'boolean'],
            'spouse' => ['nullable', 'array'],
            'spouse.full_name' => ['nullable', 'string', 'max:255'],
            'spouse.address' => ['nullable', 'string', 'max:255'],
            'spouse.birth_year' => ['nullable', 'digits:4'],
        ]);

        $memberId = (int) $this->resolveSingleId(
            $validated,
            ['member_id', 'person_user_id', 'primary_child_id'],
            'member_id'
        );
        $spouseId = $this->resolveSingleId(
            $validated,
            ['spouse_id', 'spouse_user_id', 'related_user_id'],
            'spouse_id'
        );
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
                $spouse = User::query()->lockForUpdate()->findOrFail((int) $spouseId);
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
                    'address' => $spouseData['address'] ?? $member->address,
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
        $validated = $request->validate([
            'spouse_id' => ['nullable', 'integer', 'exists:users,user_id'],
            'spouse' => ['nullable', 'array'],
            'spouse.full_name' => ['sometimes', 'string', 'max:255'],
            'spouse.address' => ['nullable', 'string', 'max:255'],
            'spouse.birth_year' => ['nullable', 'digits:4'],
            'member_id' => ['prohibited'],
            'marriage_order' => ['prohibited'],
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
                $candidate = User::query()->lockForUpdate()->findOrFail((int) $validated['spouse_id']);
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
                        'address' => $spouseData['address'] ?? $member->address,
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

    public function destroy(int $id, FamilyTreeRepairService $repair)
    {
        $result = DB::transaction(function () use ($id, $repair) {
            $marriage = Marriage::query()->lockForUpdate()->findOrFail($id);
            if (ParentChildRelation::where('marriage_id', $marriage->marriage_id)->exists()) {
                return ['deleted' => false];
            }

            $memberId = (int) $marriage->member_id;
            $spouse = $marriage->spouse;
            $avatar = null;
            $marriage->delete();
            if ($spouse && ! $spouse->is_family_member && ! $this->personIsStructurallyReferenced($spouse)) {
                $avatar = $spouse->avatar;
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
            Storage::disk('public')->delete($result['avatar']);
        }

        return response()->json(['message' => 'Pernikahan berhasil dihapus']);
    }

    private function assertEligibleSpouse(User $member, User $spouse, ?int $ignoreMarriageId = null): void
    {
        if ($spouse->is_family_member) {
            throw ValidationException::withMessages([
                'spouse_id' => 'Anggota inti tidak dapat dijadikan pasangan melalui API umum; relasi internal harus diverifikasi kurator.',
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
            'member' => $this->personResponse($marriage->member),
            'spouse' => $marriage->spouse ? $this->personResponse($marriage->spouse) : null,
            'children' => $marriage->childRelations
                ->map(fn (ParentChildRelation $relation) => array_merge(
                    $this->personResponse($relation->child) ?? [],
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

    private function personResponse(?User $person): ?array
    {
        if (! $person) {
            return null;
        }

        return [
            'user_id' => $person->user_id,
            'family_tree_id' => $person->family_tree_id,
            'nit' => $person->legacy_family_tree_id,
            'level' => $person->level,
            'full_name' => $person->full_name,
            'address' => $person->address,
            'birth_year' => $person->birth_year,
            'avatar' => $person->avatar,
            'source' => $person->source,
            'source_page' => $person->source_page,
            'source_notes' => $person->source_notes,
            'verification_status' => $person->verification_status,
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

    private function resolveSingleId(array $validated, array $keys, string $errorField): ?int
    {
        $values = collect($keys)
            ->filter(fn (string $key) => array_key_exists($key, $validated) && $validated[$key] !== null)
            ->map(fn (string $key) => (int) $validated[$key])
            ->unique()
            ->values();

        if ($values->count() > 1) {
            throw ValidationException::withMessages([
                $errorField => 'Field alias yang dikirim harus menunjuk user yang sama.',
            ]);
        }

        return $values->first();
    }
}
