<?php

namespace App\Http\Controllers;

use App\Enums\ParentChildRelationshipType;
use App\Enums\PersonGender;
use App\Http\Requests\StoreChildRequest;
use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use App\Services\AvatarStorageService;
use App\Services\FamilyAccessService;
use App\Services\FamilyNitService;
use App\Services\FamilyTreeIdService;
use App\Services\FamilyTreeRepairService;
use App\Services\MarriageRoleService;
use App\Support\PersonResponse;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;

class FamilyMemberController extends Controller
{
    public function __construct(
        private readonly FamilyAccessService $familyAccess,
        private readonly PersonResponse $people,
        private readonly AvatarStorageService $avatars,
        private readonly MarriageRoleService $marriageRoles
    ) {}

    public function index(Request $request)
    {
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $keyword = trim((string) ($validated['keyword'] ?? ''));
        $members = User::query()
            ->with('parentChildRelation')
            ->whereIn('user_id', $this->familyAccess->memberIds($actor))
            ->where('is_family_member', true)
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($query) use ($keyword) {
                    $query->where('family_tree_id', 'like', "%{$keyword}%")
                        ->orWhere('legacy_family_tree_id', 'like', "%{$keyword}%")
                        ->orWhereHas('nitAliases', fn ($aliases) => $aliases
                            ->where('nit', 'like', "%{$keyword}%"))
                        ->orWhere('full_name', 'like', "%{$keyword}%");
                });
            })
            ->orderBy('family_tree_id')
            ->paginate((int) ($validated['per_page'] ?? 25));

        return response()->json([
            'message' => 'Daftar anggota pada keluarga pengguna yang sedang login',
            'data' => collect($members->items())
                ->map(fn (User $member) => $this->people->presentWithParentRelation($member))
                ->all(),
            'meta' => [
                'authenticated_member_id' => (int) $actor->getKey(),
                'family_root_id' => $this->familyAccess->rootId($actor),
                'current_page' => $members->currentPage(),
                'per_page' => $members->perPage(),
                'last_page' => $members->lastPage(),
                'total' => $members->total(),
            ],
        ]);
    }

    public function show(Request $request, int $id)
    {
        $member = User::with('parentChildRelation')->findOrFail($id);
        $this->familyAccess->authorize($request->user(), $member);

        return response()->json([
            'message' => 'Detail anggota keluarga',
            'data' => $this->people->presentWithParentRelation($member),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $member = User::findOrFail($id);
        $this->familyAccess->authorize($request->user(), $member);
        $familyRootId = $this->familyAccess->rootId($member);
        if ($familyRootId === null) {
            throw ValidationException::withMessages([
                'family_tree' => 'Root keluarga target tidak dapat ditentukan dari relasi eksplisit.',
            ]);
        }

        $validated = $request->validate([
            'nit' => ['missing'],
            'legacy_family_tree_id' => ['missing'],
            'user_id' => ['missing'],
            'member_id' => ['missing'],
            'actor_id' => ['missing'],
            'authenticated_member_id' => ['missing'],
            'full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'gender' => ['sometimes', 'nullable', new Enum(PersonGender::class)],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'birth_year' => ['sometimes', 'nullable', 'digits:4'],
            'avatar' => ['missing'],
            'family_tree_id' => ['missing'],
            'level' => ['missing'],
            'parent_id' => ['missing'],
            'parent_marriage_id' => ['missing'],
            'marriage_id' => ['missing'],
            'marriage_order' => ['missing'],
            'member_role' => ['missing'],
            'spouse_role' => ['missing'],
            'family_head_user_id' => ['missing'],
            'family_head_position' => ['missing'],
            'relation_id' => ['missing'],
            'relationship_type' => ['missing'],
            'lineage_order' => ['missing'],
            'child_order' => ['missing'],
            'is_family_member' => ['missing'],
        ]);

        if ($validated === []) {
            throw ValidationException::withMessages([
                'family_member' => 'Kirim minimal satu data keluarga untuk diperbarui.',
            ]);
        }

        $member = DB::transaction(function () use ($id, $familyRootId, $validated) {
            $familyRoot = User::query()->lockForUpdate()->findOrFail($familyRootId);
            $member = $familyRootId === $id
                ? $familyRoot
                : User::query()->lockForUpdate()->findOrFail($id);

            if (array_key_exists('gender', $validated)) {
                $this->assertGenderUpdateCompatible($member, $validated['gender']);
            }

            $member->update(array_merge($validated, [
                'source' => 'user_input',
                'verification_status' => 'unverified',
            ]));

            return $member->fresh()->load('parentChildRelation');
        }, 3);

        return response()->json([
            'message' => 'Data anggota keluarga berhasil diperbarui',
            'data' => $this->people->presentWithParentRelation($member),
        ]);
    }

    public function destroy(
        Request $request,
        int $id,
        FamilyTreeRepairService $repair
    ) {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::findOrFail($id);
        $this->familyAccess->authorize($actor, $target);
        $familyRootId = $this->familyAccess->rootId($target);
        if ($familyRootId === null) {
            throw ValidationException::withMessages([
                'family_tree' => 'Root keluarga target tidak dapat ditentukan dari relasi eksplisit.',
            ]);
        }

        if ((int) $actor->getKey() === (int) $target->getKey()) {
            return response()->json([
                'message' => 'Anggota yang sedang login tidak dapat menghapus akun dirinya sendiri.',
            ], 409);
        }

        $request->validate(['confirm' => ['required', 'accepted']]);

        $result = DB::transaction(function () use ($id, $familyRootId, $repair) {
            $familyRoot = User::query()->lockForUpdate()->findOrFail($familyRootId);
            $member = $familyRootId === $id
                ? $familyRoot
                : User::query()->lockForUpdate()->findOrFail($id);

            if ($member->marriages()->exists() || $member->childRelations()->exists()) {
                return [
                    'deleted' => false,
                    'message' => 'Anggota masih mempunyai pernikahan atau keturunan. Hapus relasi turunannya terlebih dahulu.',
                ];
            }

            if ($member->marriagesAsSpouse()->exists()) {
                return [
                    'deleted' => false,
                    'message' => 'Data orang masih digunakan sebagai pasangan. Hapus pernikahannya terlebih dahulu.',
                ];
            }

            $avatar = $member->avatar;
            $member->tokens()->delete();
            $member->parentChildRelation()->lockForUpdate()->first()?->delete();
            $member->delete();

            $report = $repair->applyForRoot($familyRootId);
            if ($report['errors'] !== []) {
                throw ValidationException::withMessages([
                    'family_tree' => 'Penghapusan dibatalkan karena graph tidak dapat dinormalisasi: '.implode(' ', $report['errors']),
                ]);
            }

            return ['deleted' => true, 'avatar' => $avatar];
        }, 3);

        if (! $result['deleted']) {
            return response()->json(['message' => $result['message']], 409);
        }

        $this->avatars->delete($result['avatar']);

        return response()->json(['message' => 'Anggota keluarga berhasil dihapus']);
    }

    public function storeChild(
        StoreChildRequest $request,
        int $parentId,
        FamilyTreeIdService $idService,
        FamilyNitService $nitService
    ) {
        $parent = User::findOrFail($parentId);
        $this->familyAccess->authorize($request->user(), $parent);
        $familyRootId = $this->familyAccess->rootId($parent);
        if ($familyRootId === null) {
            throw ValidationException::withMessages([
                'parent_id' => 'Root keluarga parent tidak dapat ditentukan dari relasi eksplisit.',
            ]);
        }

        $validated = $request->validated();
        $relationshipType = ParentChildRelationshipType::from($validated['relationship_type']);

        try {
            $relation = DB::transaction(function () use (
                $validated,
                $parentId,
                $idService,
                $nitService,
                $relationshipType,
                $familyRootId
            ) {
                $familyRoot = User::query()->lockForUpdate()->findOrFail($familyRootId);
                $parent = $familyRootId === $parentId
                    ? $familyRoot
                    : User::query()->lockForUpdate()->findOrFail($parentId);
                if (
                    ! $parent->is_family_member
                    || $parent->level === null
                    || trim((string) $parent->family_tree_id) === ''
                    || trim((string) $parent->legacy_family_tree_id) === ''
                ) {
                    throw ValidationException::withMessages([
                        'parent_id' => 'Parent harus anggota keluarga yang sudah mempunyai NIT, ID, dan level.',
                    ]);
                }

                $directRelations = ParentChildRelation::query()
                    ->where('parent_id', $parent->user_id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                $maximumLineageOrder = (int) $directRelations->max('lineage_order');
                if ($maximumLineageOrder >= 4294967295) {
                    throw ValidationException::withMessages([
                        'parent_id' => 'Parent sudah mencapai batas urutan keturunan langsung.',
                    ]);
                }
                $lineageOrder = $maximumLineageOrder + 1;
                $nit = $nitService->childNit($parent, $lineageOrder);
                if (strlen($nit) > 255) {
                    throw ValidationException::withMessages([
                        'parent_id' => 'NIT turunan yang dihasilkan melebihi batas penyimpanan.',
                    ]);
                }

                $marriage = null;
                $childOrder = null;
                $marriageId = isset($validated['marriage_id'])
                    ? (int) $validated['marriage_id']
                    : null;

                if ($marriageId !== null) {
                    $marriage = Marriage::query()
                        ->where('member_id', $parent->user_id)
                        ->lockForUpdate()
                        ->find($marriageId);
                    if (! $marriage) {
                        throw ValidationException::withMessages([
                            'marriage_id' => 'Pernikahan tidak dimiliki oleh parent yang dipilih.',
                        ]);
                    }

                    $maximumChildOrder = (int) $directRelations
                        ->where('marriage_id', $marriage->marriage_id)
                        ->max('child_order');
                    if ($maximumChildOrder >= 65535) {
                        throw ValidationException::withMessages([
                            'marriage_id' => 'Pernikahan sudah mencapai batas urutan anak.',
                        ]);
                    }
                    $childOrder = $maximumChildOrder + 1;
                } elseif ($relationshipType === ParentChildRelationshipType::BIOLOGICAL) {
                    throw ValidationException::withMessages([
                        'marriage_id' => 'Anak kandung wajib dikaitkan dengan pernikahan parent.',
                    ]);
                }

                $familyTreeId = $marriage instanceof Marriage
                    ? $idService->childId($parent, (int) $marriage->marriage_order, $childOrder)
                    : $idService->adoptionId($parent, $lineageOrder);
                if (strlen($familyTreeId) > 255) {
                    throw ValidationException::withMessages([
                        'parent_id' => 'Family tree ID turunan yang dihasilkan melebihi batas penyimpanan.',
                    ]);
                }

                $child = User::create([
                    'family_tree_id' => $familyTreeId,
                    'legacy_family_tree_id' => $nit,
                    'parent_id' => $parent->user_id,
                    'parent_marriage_id' => $marriage?->marriage_id,
                    'child_order' => $childOrder,
                    'level' => (int) $parent->level + 1,
                    'is_family_member' => true,
                    'full_name' => $validated['full_name'],
                    'gender' => $validated['gender'] ?? null,
                    'address' => $validated['address'] ?? null,
                    'birth_year' => $validated['birth_year'] ?? null,
                    'source' => 'user_input',
                    'verification_status' => 'unverified',
                ]);

                $relation = ParentChildRelation::create([
                    'parent_id' => $parent->user_id,
                    'child_id' => $child->user_id,
                    'marriage_id' => $marriage?->marriage_id,
                    'relationship_type' => $relationshipType->value,
                    'lineage_order' => $lineageOrder,
                    'child_order' => $childOrder,
                    'verification_status' => 'unverified',
                ]);

                return $relation->load('child');
            }, 3);
        } catch (QueryException $exception) {
            if (! in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'child' => 'Anak gagal dibuat karena identifier atau urutan baru sudah digunakan. Silakan coba kembali.',
            ]);
        }

        return response()->json([
            'message' => $relationshipType === ParentChildRelationshipType::ADOPTED
                ? 'Anak adopsi berhasil ditambahkan'
                : 'Anak berhasil ditambahkan',
            'data' => $this->people->presentFlattenedChildRelation($relation),
        ], 201);
    }

    public function export(Request $request)
    {
        /** @var User $actor */
        $actor = $request->user();
        $rows = User::query()
            ->whereIn('user_id', $this->familyAccess->memberIds($actor))
            ->where('is_family_member', true)
            ->orderBy('family_tree_id')
            ->get()
            ->map(fn (User $member) => [
                $member->family_tree_id,
                $member->legacy_family_tree_id,
                $member->level,
                $member->full_name,
                $member->address,
                $member->birth_year,
                $member->source,
                $member->verification_status,
                $member->source_page,
                $member->gender?->value,
            ])
            ->all();

        $export = new class($rows) implements FromArray, WithHeadings
        {
            public function __construct(private array $rows) {}

            public function array(): array
            {
                return $this->rows;
            }

            public function headings(): array
            {
                return ['Family Tree ID', 'NIT', 'Level', 'Nama', 'Alamat', 'Tahun Lahir', 'Sumber', 'Verifikasi', 'Halaman Sumber', 'Gender'];
            }
        };

        return Excel::download(
            $export,
            'silsilah-member-'.$actor->user_id.'.xlsx'
        );
    }

    private function assertGenderUpdateCompatible(User $member, mixed $gender): void
    {
        $proposedGender = is_string($gender)
            ? PersonGender::from($gender)
            : null;

        try {
            $this->marriageRoles->assertGenderCompatibleWithClassifiedMarriages(
                $member,
                $proposedGender
            );
        } catch (DomainException $exception) {
            throw ValidationException::withMessages([
                'gender' => $exception->getMessage(),
            ]);
        }
    }
}
