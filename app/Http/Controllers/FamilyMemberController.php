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
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;

class FamilyMemberController extends Controller
{
    public function __construct(
        private readonly FamilyAccessService $familyAccess,
        private readonly PersonResponse $people,
        private readonly AvatarStorageService $avatars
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
            ->whereIn('user_id', $this->familyAccess->memberIds($actor))
            ->where('is_family_member', true)
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($query) use ($keyword) {
                    $query->where('family_tree_id', 'like', "%{$keyword}%")
                        ->orWhere('legacy_family_tree_id', 'like', "%{$keyword}%")
                        ->orWhere('full_name', 'like', "%{$keyword}%");
                });
            })
            ->orderBy('family_tree_id')
            ->paginate((int) ($validated['per_page'] ?? 25));

        return response()->json([
            'message' => 'Daftar anggota pada keluarga pengguna yang sedang login',
            'data' => collect($members->items())
                ->map(fn (User $member) => $this->people->present($member))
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
        $member = User::findOrFail($id);
        $this->familyAccess->authorize($request->user(), $member);

        return response()->json([
            'message' => 'Detail anggota keluarga',
            'data' => $this->people->present($member),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $member = User::findOrFail($id);
        $this->familyAccess->authorize($request->user(), $member);

        $validated = $request->validate([
            'nit' => ['missing'],
            'legacy_family_tree_id' => ['missing'],
            'user_id' => ['missing'],
            'member_id' => ['missing'],
            'actor_id' => ['missing'],
            'authenticated_member_id' => ['missing'],
            'full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'birth_year' => ['sometimes', 'nullable', 'digits:4'],
            'avatar' => ['missing'],
            'family_tree_id' => ['missing'],
            'level' => ['missing'],
            'parent_id' => ['missing'],
            'parent_marriage_id' => ['missing'],
            'child_order' => ['missing'],
            'is_family_member' => ['missing'],
        ]);

        if ($validated === []) {
            throw ValidationException::withMessages([
                'family_member' => 'Kirim minimal satu data keluarga untuk diperbarui.',
            ]);
        }

        $member->update(array_merge($validated, [
            'source' => 'user_input',
            'verification_status' => 'unverified',
        ]));

        return response()->json([
            'message' => 'Data anggota keluarga berhasil diperbarui',
            'data' => $this->people->present($member->fresh()),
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

        if ((int) $actor->getKey() === (int) $target->getKey()) {
            return response()->json([
                'message' => 'Anggota yang sedang login tidak dapat menghapus akun dirinya sendiri.',
            ], 409);
        }

        $request->validate(['confirm' => ['required', 'accepted']]);

        $result = DB::transaction(function () use ($id, $repair) {
            $member = User::query()->lockForUpdate()->findOrFail($id);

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

            $report = $repair->apply();
            if ($report['errors'] !== []) {
                throw ValidationException::withMessages([
                    'family_tree' => 'Penghapusan dibatalkan karena graph tidak dapat dinormalisasi: '.implode(' ', $report['errors']),
                ]);
            }

            return ['deleted' => true, 'avatar' => $avatar];
        });

        if (! $result['deleted']) {
            return response()->json(['message' => $result['message']], 409);
        }

        $this->avatars->delete($result['avatar']);

        return response()->json(['message' => 'Anggota keluarga berhasil dihapus']);
    }

    public function storeChild(
        Request $request,
        int $parentId,
        FamilyTreeIdService $idService
    ) {
        $parent = User::findOrFail($parentId);
        $this->familyAccess->authorize($request->user(), $parent);

        $validated = $request->validate([
            'marriage_id' => ['nullable', 'integer'],
            'nit' => ['required', 'string', 'max:255', 'unique:users,legacy_family_tree_id'],
            'full_name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'birth_year' => ['nullable', 'digits:4'],
            'avatar' => ['missing'],
            'user_id' => ['missing'],
            'member_id' => ['missing'],
            'actor_id' => ['missing'],
            'authenticated_member_id' => ['missing'],
            'parent_id' => ['missing'],
            'legacy_family_tree_id' => ['missing'],
            'family_tree_id' => ['missing'],
            'level' => ['missing'],
            'child_order' => ['missing'],
        ]);

        $child = DB::transaction(function () use ($validated, $parentId, $idService) {
            $parent = User::query()->lockForUpdate()->findOrFail($parentId);
            if (! $parent->is_family_member || $parent->level === null || $parent->family_tree_id === null) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Parent harus anggota keluarga yang sudah mempunyai ID dan level.',
                ]);
            }

            $marriage = $this->resolveMarriageForChild($parent, $validated['marriage_id'] ?? null);
            $childOrder = (int) ParentChildRelation::query()
                ->where('marriage_id', $marriage->marriage_id)
                ->max('child_order') + 1;

            $child = User::create([
                'family_tree_id' => $idService->childId($parent, $marriage->marriage_order, $childOrder),
                'legacy_family_tree_id' => $validated['nit'],
                'parent_id' => $parent->user_id,
                'parent_marriage_id' => $marriage->marriage_id,
                'child_order' => $childOrder,
                'level' => $parent->level + 1,
                'is_family_member' => true,
                'full_name' => $validated['full_name'],
                'address' => $validated['address'] ?? null,
                'birth_year' => $validated['birth_year'] ?? null,
                'source' => 'user_input',
                'verification_status' => 'unverified',
            ]);

            ParentChildRelation::create([
                'parent_id' => $parent->user_id,
                'child_id' => $child->user_id,
                'marriage_id' => $marriage->marriage_id,
                'child_order' => $childOrder,
                'verification_status' => 'unverified',
            ]);

            return $child;
        });

        return response()->json([
            'message' => 'Anak berhasil ditambahkan ke pernikahan yang dipilih',
            'data' => $this->people->present($child),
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
                return ['Family Tree ID', 'NIT', 'Level', 'Nama', 'Alamat', 'Tahun Lahir', 'Sumber', 'Verifikasi', 'Halaman Sumber'];
            }
        };

        return Excel::download(
            $export,
            'silsilah-member-'.$actor->user_id.'.xlsx'
        );
    }

    private function resolveMarriageForChild(User $parent, ?int $marriageId): Marriage
    {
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

            return $marriage;
        }

        $marriages = Marriage::query()
            ->where('member_id', $parent->user_id)
            ->lockForUpdate()
            ->get();
        if ($marriages->count() !== 1) {
            throw ValidationException::withMessages([
                'marriage_id' => $marriages->isEmpty()
                    ? 'Buat data pernikahan parent terlebih dahulu.'
                    : 'Parent memiliki lebih dari satu pernikahan; marriage_id wajib dipilih.',
            ]);
        }

        return $marriages->first();
    }
}
