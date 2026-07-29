<?php

namespace App\Http\Controllers;

use App\Enums\MarriageRole;
use App\Enums\PersonGender;
use App\Http\Requests\StoreMarriageRequest;
use App\Http\Requests\UpdateMarriageRequest;
use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use App\Services\AvatarStorageService;
use App\Services\FamilyAccessService;
use App\Services\FamilyTreeIdService;
use App\Services\FamilyTreeRepairService;
use App\Services\MarriageRoleService;
use App\Support\PersonResponse;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarriageController extends Controller
{
    public function __construct(
        private readonly AvatarStorageService $avatars,
        private readonly FamilyAccessService $familyAccess,
        private readonly PersonResponse $people,
        private readonly MarriageRoleService $roles
    ) {}

    public function index(Request $request, int $memberId)
    {
        $member = User::findOrFail($memberId);
        $this->familyAccess->authorize($request->user(), $member);

        return response()->json([
            'message' => 'Daftar pernikahan anggota keluarga',
            'data' => $member->participatingMarriagesQuery()
                ->with(['member', 'spouse', 'childRelations.child'])
                ->orderBy('marriage_order')
                ->orderBy('marriage_id')
                ->get()
                ->map(fn (Marriage $marriage) => $this->marriageResponse($marriage, $member))
                ->all(),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $marriage = Marriage::with(['member', 'spouse', 'childRelations.child'])->findOrFail($id);
        $perspective = $this->resolveReadPerspective($request->user(), $marriage);

        return response()->json([
            'message' => 'Detail pernikahan',
            'data' => $this->marriageResponse($marriage, $perspective),
        ]);
    }

    public function store(
        StoreMarriageRequest $request,
        int $memberId,
        FamilyTreeIdService $idService
    ) {
        $member = User::findOrFail($memberId);
        $this->familyAccess->authorize($request->user(), $member);
        $familyRootId = $this->familyAccess->rootId($member);
        if ($familyRootId === null) {
            throw ValidationException::withMessages([
                'member_id' => 'Root keluarga member tidak dapat ditentukan dari relasi eksplisit.',
            ]);
        }

        $validated = $request->validated();
        $memberRole = MarriageRole::from($validated['member_role']);
        $spouseRole = $this->roles->complementaryRole($memberRole);

        $spouseData = $validated['spouse'] ?? [];
        $spouseUnknown = (bool) ($validated['spouse_unknown'] ?? false);
        $hasInlineSpouse = ! empty($spouseData['full_name']);

        if (! $hasInlineSpouse && ! $spouseUnknown) {
            throw ValidationException::withMessages([
                'spouse' => 'Isi data spouse atau tandai spouse_unknown.',
            ]);
        }
        if ($hasInlineSpouse && $spouseUnknown) {
            throw ValidationException::withMessages([
                'spouse' => 'Gunakan tepat satu sumber pasangan: objek spouse atau spouse_unknown.',
            ]);
        }

        try {
            $marriage = DB::transaction(function () use (
                $memberId,
                $spouseData,
                $spouseUnknown,
                $idService,
                $familyRootId,
                $memberRole,
                $spouseRole
            ) {
                $familyRoot = User::query()->lockForUpdate()->findOrFail($familyRootId);
                $member = $familyRootId === $memberId
                    ? $familyRoot
                    : User::query()->lockForUpdate()->findOrFail($memberId);
                if (! $member->is_family_member || $member->family_tree_id === null || $member->level === null) {
                    throw ValidationException::withMessages([
                        'member_id' => 'Pernikahan harus dimiliki anggota keluarga yang sudah mempunyai ID dan level.',
                    ]);
                }

                $maximumOrder = (int) Marriage::where('member_id', $member->user_id)->max('marriage_order');
                if ($maximumOrder >= 65535) {
                    throw ValidationException::withMessages([
                        'member_id' => 'Anggota sudah mencapai batas urutan pernikahan.',
                    ]);
                }
                $order = $maximumOrder + 1;
                $spouse = null;

                if (! $spouseUnknown) {
                    $spouseFamilyTreeId = $idService->spouseId($member, $order);
                    if (strlen($spouseFamilyTreeId) > 255) {
                        throw ValidationException::withMessages([
                            'member_id' => 'Family tree ID pasangan yang dihasilkan melebihi batas penyimpanan.',
                        ]);
                    }
                    $spouse = User::create([
                        'family_tree_id' => $spouseFamilyTreeId,
                        'level' => $member->level,
                        'is_family_member' => false,
                        'full_name' => $spouseData['full_name'],
                        'gender' => $spouseData['gender'] ?? null,
                        'address' => $spouseData['address'] ?? null,
                        'birth_year' => $spouseData['birth_year'] ?? null,
                        'source' => 'user_input',
                        'verification_status' => 'unverified',
                    ]);

                    try {
                        $this->roles->assertGenderMatchesRole($spouse, $spouseRole);
                    } catch (DomainException $exception) {
                        throw ValidationException::withMessages([
                            'spouse.gender' => $exception->getMessage(),
                        ]);
                    }
                }

                $this->roles->assertAssignment(
                    $member,
                    $spouse,
                    $memberRole,
                    $spouseRole
                );

                return Marriage::create([
                    'member_id' => $member->user_id,
                    'spouse_id' => $spouse?->user_id,
                    'member_role' => $memberRole,
                    'spouse_role' => $spouseRole,
                    'status' => $validated['status'] ?? 'married',
                    'marriage_order' => $order,
                    'source' => 'user_input',
                    'verification_status' => 'unverified',
                ]);
            }, 3);
        } catch (DomainException $exception) {
            $this->throwRoleValidation($exception);
        } catch (QueryException $exception) {
            $this->throwIdentifierConflict($exception, 'Pernikahan gagal dibuat karena urutan atau ID pasangan sudah digunakan.');
        }

        return response()->json([
            'message' => 'Pernikahan berhasil ditambahkan',
            'data' => $this->marriageResponse(
                $marriage->load(['member', 'spouse', 'childRelations.child']),
                $member
            ),
        ], 201);
    }

    public function update(
        UpdateMarriageRequest $request,
        int $id,
        FamilyTreeIdService $idService
    ) {
        $authorizationMarriage = Marriage::with('member')->findOrFail($id);
        $this->familyAccess->authorize($request->user(), $authorizationMarriage->member);
        $familyRootId = $this->familyAccess->rootId($authorizationMarriage->member);
        if ($familyRootId === null) {
            throw ValidationException::withMessages([
                'marriage' => 'Root keluarga pernikahan tidak dapat ditentukan dari relasi eksplisit.',
            ]);
        }

        $validated = $request->validated();

        $hasSpouseData = array_key_exists('spouse', $validated);
        $hasMemberRole = array_key_exists('member_role', $validated);
        $hasStatus = array_key_exists('status', $validated);
        if (! $hasSpouseData && ! $hasMemberRole && ! $hasStatus) {
            throw ValidationException::withMessages([
                'marriage' => 'Kirim status, member_role, atau objek spouse yang berisi fakta pasangan.',
            ]);
        }

        try {
            $marriage = DB::transaction(function () use (
                $id,
                $idService,
                $validated,
                $familyRootId,
                $hasSpouseData
            ) {
                $snapshot = Marriage::query()->findOrFail($id);
                $memberId = (int) $snapshot->member_id;

                // Every structural mutation locks the owning member before the
                // marriage/relation rows. Keeping one lock order prevents a child
                // create and marriage update from deadlocking each other.
                $familyRoot = User::query()->lockForUpdate()->findOrFail($familyRootId);
                $member = $familyRootId === $memberId
                    ? $familyRoot
                    : User::query()->lockForUpdate()->findOrFail($memberId);
                $marriage = Marriage::query()->lockForUpdate()->findOrFail($id);
                if ((int) $marriage->member_id !== $memberId) {
                    throw ValidationException::withMessages([
                        'marriage' => 'Pernikahan berubah saat diproses. Muat ulang data lalu coba kembali.',
                    ]);
                }

                $spouseIds = collect([$marriage->spouse_id])
                    ->filter(fn ($spouseId) => $spouseId !== null)
                    ->map(fn ($spouseId) => (int) $spouseId)
                    ->unique()
                    ->sort()
                    ->values();
                $lockedSpouses = $spouseIds->isEmpty()
                    ? collect()
                    : User::query()
                        ->whereKey($spouseIds->all())
                        ->orderBy('user_id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy(fn (User $spouse) => (int) $spouse->getKey());
                $currentSpouse = $marriage->spouse_id === null
                    ? null
                    : $lockedSpouses->get((int) $marriage->spouse_id);
                if ($marriage->spouse_id !== null && ! $currentSpouse instanceof User) {
                    throw ValidationException::withMessages([
                        'spouse' => 'Record pasangan saat ini tidak ditemukan.',
                    ]);
                }

                $spouseData = $validated['spouse'] ?? [];
                $requestedMemberRole = isset($validated['member_role'])
                    ? MarriageRole::from($validated['member_role'])
                    : null;
                $isRoleClassified = $marriage->hasComplementaryRoles();

                if ($requestedMemberRole instanceof MarriageRole) {
                    if (
                        $isRoleClassified
                        && $marriage->member_role !== $requestedMemberRole
                    ) {
                        throw ValidationException::withMessages([
                            'member_role' => 'Role pernikahan yang sudah diklasifikasikan tidak dapat diubah.',
                        ]);
                    }

                    $requestedSpouseRole = $requestedMemberRole->opposite();
                    $this->roles->assertClassification(
                        $member,
                        $currentSpouse,
                        $requestedMemberRole,
                        $requestedSpouseRole,
                        $marriage
                    );

                    if (! $isRoleClassified) {
                        $marriage->update([
                            'member_role' => $requestedMemberRole,
                            'spouse_role' => $requestedSpouseRole,
                            'source' => 'user_input',
                            'verification_status' => 'unverified',
                        ]);
                        $isRoleClassified = true;
                    }
                }

                if (array_key_exists('status', $validated) && $validated['status'] !== null) {
                    $marriage->update([
                        'status' => $validated['status'],
                    ]);
                }

                if (
                    $currentSpouse === null
                    && $hasSpouseData
                    && ! $isRoleClassified
                ) {
                    throw ValidationException::withMessages([
                        'member_role' => 'member_role wajib dikirim saat melengkapi pasangan pada marriage legacy.',
                    ]);
                }

                if ($hasSpouseData) {
                    if ($currentSpouse) {
                        if ($currentSpouse->is_family_member) {
                            throw ValidationException::withMessages([
                                'spouse' => 'Profil pasangan anggota inti harus diperbarui melalui endpoint anggota keluarga.',
                            ]);
                        }
                        if ($spouseData === []) {
                            throw ValidationException::withMessages(['spouse' => 'Isi minimal satu data pasangan.']);
                        }

                        if (array_key_exists('gender', $spouseData)) {
                            $proposedGender = $spouseData['gender'] === null
                                ? null
                                : PersonGender::from($spouseData['gender']);
                            try {
                                $this->roles->assertGenderCompatibleWithClassifiedMarriages(
                                    $currentSpouse,
                                    $proposedGender
                                );
                            } catch (DomainException $exception) {
                                throw ValidationException::withMessages([
                                    'spouse.gender' => $exception->getMessage(),
                                ]);
                            }
                        }

                        $currentSpouse->update(array_merge($spouseData, [
                            'source' => 'user_input',
                            'verification_status' => 'unverified',
                        ]));

                        if ($isRoleClassified) {
                            $this->roles->assertClassification(
                                $member,
                                $currentSpouse,
                                $marriage->member_role,
                                $marriage->spouse_role,
                                $marriage
                            );
                        }
                    } else {
                        if (empty($spouseData['full_name'])) {
                            throw ValidationException::withMessages([
                                'spouse.full_name' => 'Nama pasangan wajib diisi untuk melengkapi pasangan yang belum diketahui.',
                            ]);
                        }

                        $spouseFamilyTreeId = $idService->spouseId($member, (int) $marriage->marriage_order);
                        if (strlen($spouseFamilyTreeId) > 255) {
                            throw ValidationException::withMessages([
                                'spouse' => 'Family tree ID pasangan yang dihasilkan melebihi batas penyimpanan.',
                            ]);
                        }
                        $spouse = User::create([
                            'family_tree_id' => $spouseFamilyTreeId,
                            'level' => $member->level,
                            'is_family_member' => false,
                            'full_name' => $spouseData['full_name'],
                            'gender' => $spouseData['gender'] ?? null,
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

                        try {
                            $this->roles->assertGenderMatchesRole(
                                $spouse,
                                $marriage->spouse_role
                            );
                        } catch (DomainException $exception) {
                            throw ValidationException::withMessages([
                                'spouse.gender' => $exception->getMessage(),
                            ]);
                        }

                        $this->roles->assertClassification(
                            $member,
                            $spouse,
                            $marriage->member_role,
                            $marriage->spouse_role,
                            $marriage
                        );
                    }
                }

                return $marriage->fresh(['member', 'spouse', 'childRelations.child']);
            }, 3);
        } catch (DomainException $exception) {
            $this->throwRoleValidation($exception);
        } catch (QueryException $exception) {
            $this->throwIdentifierConflict($exception, 'Pasangan gagal dilengkapi karena ID yang dihasilkan sudah digunakan.');
        }

        return response()->json([
            'message' => 'Data pernikahan berhasil diperbarui',
            'data' => $this->marriageResponse($marriage),
        ]);
    }

    public function destroy(Request $request, int $id, FamilyTreeRepairService $repair)
    {
        $authorizationMarriage = Marriage::with('member')->findOrFail($id);
        $this->familyAccess->authorize($request->user(), $authorizationMarriage->member);
        $familyRootId = $this->familyAccess->rootId($authorizationMarriage->member);
        if ($familyRootId === null) {
            throw ValidationException::withMessages([
                'marriage' => 'Root keluarga pernikahan tidak dapat ditentukan dari relasi eksplisit.',
            ]);
        }

        $result = DB::transaction(function () use ($id, $repair, $familyRootId) {
            $snapshot = Marriage::query()->findOrFail($id);
            $memberId = (int) $snapshot->member_id;
            $familyRoot = User::query()->lockForUpdate()->findOrFail($familyRootId);
            if ($familyRootId !== $memberId) {
                User::query()->lockForUpdate()->findOrFail($memberId);
            }
            $marriage = Marriage::query()->lockForUpdate()->findOrFail($id);
            if ((int) $marriage->member_id !== $memberId) {
                throw ValidationException::withMessages([
                    'marriage' => 'Pernikahan berubah saat diproses. Muat ulang data lalu coba kembali.',
                ]);
            }
            if (ParentChildRelation::where('marriage_id', $marriage->marriage_id)->exists()) {
                return ['deleted' => false];
            }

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
            $report = $repair->applyForRoot($familyRootId);
            if ($report['errors'] !== []) {
                throw ValidationException::withMessages([
                    'family_tree' => 'Penghapusan dibatalkan karena graph tidak dapat dinormalisasi: '.implode(' ', $report['errors']),
                ]);
            }

            return ['deleted' => true, 'avatar' => $avatar];
        }, 3);

        if (! $result['deleted']) {
            return response()->json(['message' => 'Pernikahan masih memiliki data anak'], 409);
        }

        if ($result['avatar']) {
            $this->avatars->delete($result['avatar']);
        }

        return response()->json(['message' => 'Pernikahan berhasil dihapus']);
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

    private function throwIdentifierConflict(QueryException $exception, string $message): never
    {
        if (! in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
            throw $exception;
        }

        throw ValidationException::withMessages(['marriage' => $message]);
    }

    private function throwRoleValidation(DomainException $exception): never
    {
        throw ValidationException::withMessages([
            'member_role' => $exception->getMessage(),
        ]);
    }

    private function marriageResponse(Marriage $marriage, ?User $perspective = null): array
    {
        $marriage->loadMissing(['member', 'spouse', 'childRelations.child']);
        $perspective ??= $marriage->member;

        if (! $marriage->hasParticipant($perspective)) {
            throw new \InvalidArgumentException('Marriage perspective must be one of its participants.');
        }

        $isCanonicalPerspective = (int) $marriage->member_id === (int) $perspective->getKey();
        $member = $isCanonicalPerspective ? $marriage->member : $marriage->spouse;
        $spouse = $isCanonicalPerspective ? $marriage->spouse : $marriage->member;
        $roleFields = $this->marriageRoleFields(
            $marriage,
            $isCanonicalPerspective,
            (int) $perspective->getKey(),
            $spouse instanceof User ? (int) $spouse->getKey() : null
        );

        return [
            'marriage_id' => $marriage->marriage_id,
            'member_id' => (int) $perspective->getKey(),
            'marriage_order' => $marriage->marriage_order,
            'status' => $marriage->status?->value ?? (is_string($marriage->status) ? $marriage->status : 'married'),
            'member_role' => $roleFields['member_role'],
            'spouse_role' => $roleFields['spouse_role'],
            'is_role_classified' => $roleFields['is_role_classified'],
            'family_head_position' => $roleFields['family_head_position'],
            'family_head_user_id' => $roleFields['family_head_user_id'],
            'member' => $this->people->present($member),
            'spouse' => $this->people->presentNullable($spouse),
            'children' => $marriage->childRelations
                ->map(fn (ParentChildRelation $relation) => $this->people
                    ->presentFlattenedChildRelation($relation))
                ->all(),
            'source' => $marriage->source,
            'source_page' => $marriage->source_page,
            'verification_status' => $marriage->verification_status,
        ];
    }

    /**
     * Role labels are returned from the requested person's perspective, while
     * member_id in storage remains the canonical lineage owner.
     *
     * @return array{
     *   member_role: ?string,
     *   spouse_role: ?string,
     *   is_role_classified: bool,
     *   family_head_position: ?string,
     *   family_head_user_id: ?int
     * }
     */
    private function marriageRoleFields(
        Marriage $marriage,
        bool $isCanonicalPerspective,
        int $memberId,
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

        $memberRole = $isCanonicalPerspective
            ? $marriage->member_role
            : $marriage->spouse_role;
        $spouseRole = $isCanonicalPerspective
            ? $marriage->spouse_role
            : $marriage->member_role;
        $familyHeadPosition = $memberRole === MarriageRole::HUSBAND
            ? 'member'
            : 'spouse';

        return [
            'member_role' => $memberRole?->value,
            'spouse_role' => $spouseRole?->value,
            'is_role_classified' => true,
            'family_head_position' => $familyHeadPosition,
            'family_head_user_id' => $familyHeadPosition === 'member'
                ? $memberId
                : ($spouseId === null ? null : (int) $spouseId),
        ];
    }

    private function resolveReadPerspective(User $actor, Marriage $marriage): User
    {
        $actorId = (int) $actor->getKey();

        if ((int) $marriage->member_id === $actorId) {
            return $marriage->member;
        }

        if ($marriage->spouse_id !== null && (int) $marriage->spouse_id === $actorId) {
            return $marriage->spouse;
        }

        if ($this->familyAccess->canManage($actor, $marriage->member)) {
            return $marriage->member;
        }

        if (
            $marriage->spouse instanceof User
            && $marriage->spouse->is_family_member
            && $this->familyAccess->canManage($actor, $marriage->spouse)
        ) {
            return $marriage->spouse;
        }

        $this->familyAccess->authorize($actor, $marriage->member);

        return $marriage->member;
    }
}
