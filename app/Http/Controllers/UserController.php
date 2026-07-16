<?php

namespace App\Http\Controllers;

use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use App\Services\FamilyTreeBuilder;
use App\Services\FamilyTreeIdService;
use App\Services\FamilyTreeRepairService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $keyword = trim((string) ($validated['keyword'] ?? ''));
        $members = User::query()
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
            'message' => 'Daftar anggota keluarga',
            'data' => collect($members->items())
                ->map(fn (User $user) => $this->personResponse($user))
                ->all(),
            'meta' => [
                'current_page' => $members->currentPage(),
                'per_page' => $members->perPage(),
                'last_page' => $members->lastPage(),
                'total' => $members->total(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nit' => ['nullable', 'required_without:legacy_family_tree_id', 'string', 'max:255', 'unique:users,legacy_family_tree_id'],
            'legacy_family_tree_id' => ['nullable', 'required_without:nit', 'string', 'max:255', 'unique:users,legacy_family_tree_id'],
            'family_tree_id' => ['required', 'string', 'max:255', 'regex:/^\d+$/', 'unique:users,family_tree_id'],
            'full_name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'birth_year' => ['nullable', 'digits:4'],
            'avatar' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        $nit = $this->resolveNitAlias($validated);
        $user = User::create([
            'family_tree_id' => $validated['family_tree_id'],
            'legacy_family_tree_id' => $nit,
            'level' => 1,
            'is_family_member' => true,
            'full_name' => $validated['full_name'],
            'address' => $validated['address'] ?? null,
            'birth_year' => $validated['birth_year'] ?? null,
            'avatar' => $this->storeAvatar($request),
            'source' => 'user_input',
            'verification_status' => 'unverified',
        ]);

        return response()->json([
            'message' => 'Anggota keluarga berhasil dibuat',
            'data' => $this->personResponse($user),
        ], 201);
    }

    public function storeWithoutTree(Request $request)
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'birth_year' => ['nullable', 'digits:4'],
            'avatar' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        $user = User::create([
            'full_name' => $validated['full_name'],
            'address' => $validated['address'] ?? null,
            'birth_year' => $validated['birth_year'] ?? null,
            'avatar' => $this->storeAvatar($request),
            'is_family_member' => false,
            'source' => 'user_input',
            'verification_status' => 'unverified',
        ]);

        return response()->json([
            'message' => 'Data calon pasangan berhasil dibuat',
            'data' => $this->personResponse($user),
        ], 201);
    }

    public function addChild(Request $request, FamilyTreeIdService $idService)
    {
        $validated = $request->validate([
            'parent_id' => ['required', 'integer', 'exists:users,user_id'],
            'marriage_id' => ['nullable', 'integer', 'exists:marriages,marriage_id'],
            'nit' => ['nullable', 'string', 'max:255', 'unique:users,legacy_family_tree_id'],
            'legacy_family_tree_id' => ['nullable', 'string', 'max:255', 'unique:users,legacy_family_tree_id'],
            'full_name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'birth_year' => ['nullable', 'digits:4'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $avatarPath = $this->storeAvatar($request);

        try {
            $child = DB::transaction(function () use ($validated, $idService, $avatarPath) {
                $parent = User::query()->lockForUpdate()->findOrFail($validated['parent_id']);
                if (! $parent->is_family_member || $parent->level === null || $parent->family_tree_id === null) {
                    throw ValidationException::withMessages([
                        'parent_id' => 'Parent harus anggota keluarga yang sudah mempunyai ID dan level.',
                    ]);
                }

                $marriage = $this->resolveMarriageForChild($parent, $validated['marriage_id'] ?? null);
                $childOrder = (int) ParentChildRelation::query()
                    ->where('marriage_id', $marriage->marriage_id)
                    ->max('child_order') + 1;

                $nit = $this->resolveNitAlias($validated);
                $child = User::create([
                    'family_tree_id' => $idService->childId($parent, $marriage->marriage_order, $childOrder),
                    'legacy_family_tree_id' => $nit,
                    'parent_id' => $parent->user_id,
                    'parent_marriage_id' => $marriage->marriage_id,
                    'child_order' => $childOrder,
                    'level' => $parent->level + 1,
                    'is_family_member' => true,
                    'full_name' => $validated['full_name'],
                    'address' => $validated['address'] ?? null,
                    'birth_year' => $validated['birth_year'] ?? null,
                    'avatar' => $avatarPath,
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
        } catch (Throwable $exception) {
            if ($avatarPath) {
                Storage::disk('public')->delete($avatarPath);
            }

            throw $exception;
        }

        return response()->json([
            'message' => 'Anak berhasil ditambahkan ke pernikahan yang dipilih',
            'data' => $this->personResponse($child),
        ], 201);
    }

    public function storeChildForMember(
        Request $request,
        int $parentId,
        FamilyTreeIdService $idService
    ) {
        $request->merge(['parent_id' => $parentId]);

        return $this->addChild($request, $idService);
    }

    public function getByTree(Request $request, string $identifier, FamilyTreeBuilder $builder)
    {
        $user = $this->resolveTreeRoot($identifier, $request->query('identifier_type'));

        return $this->treeResponse($user, $builder);
    }

    public function getByTechnicalTree(string $identifier, FamilyTreeBuilder $builder)
    {
        return $this->treeResponse($this->resolveTreeRoot($identifier, 'family_tree_id'), $builder);
    }

    public function getByNitTree(string $identifier, FamilyTreeBuilder $builder)
    {
        return $this->treeResponse($this->resolveTreeRoot($identifier, 'nit'), $builder);
    }

    private function treeResponse(?User $user, FamilyTreeBuilder $builder)
    {
        if (! $user) {
            return response()->json(['message' => 'ID silsilah atau NIT tidak ditemukan'], 404);
        }

        return response()->json($builder->build($user));
    }

    public function updateProfile(Request $request, int $id)
    {
        $user = User::findOrFail($id);
        $validated = $request->validate([
            'nit' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('users', 'legacy_family_tree_id')->ignore($user->user_id, 'user_id'),
            ],
            'legacy_family_tree_id' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('users', 'legacy_family_tree_id')->ignore($user->user_id, 'user_id'),
            ],
            'full_name' => ['sometimes', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'birth_year' => ['nullable', 'digits:4'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'family_tree_id' => ['prohibited'],
            'level' => ['prohibited'],
            'parent_id' => ['prohibited'],
            'parent_marriage_id' => ['prohibited'],
            'child_order' => ['prohibited'],
            'is_family_member' => ['prohibited'],
        ]);

        if ($request->exists('nit') || $request->exists('legacy_family_tree_id')) {
            $validated['legacy_family_tree_id'] = $this->resolveNitAlias($validated);
            unset($validated['nit']);
        }

        $factualFields = collect($validated)
            ->only(['legacy_family_tree_id', 'full_name', 'address', 'birth_year'])
            ->all();
        if ($factualFields !== []) {
            $validated['source'] = 'user_input';
            $validated['verification_status'] = 'unverified';
        }

        if ($request->hasFile('avatar')) {
            $newAvatar = $this->storeAvatar($request);
            $oldAvatar = $user->avatar;
            $validated['avatar'] = $newAvatar;
            $user->update($validated);
            if ($oldAvatar) {
                Storage::disk('public')->delete($oldAvatar);
            }
        } elseif ($request->exists('avatar') && ($validated['avatar'] ?? null) === null) {
            $oldAvatar = $user->avatar;
            $validated['avatar'] = null;
            $user->update($validated);
            if ($oldAvatar) {
                Storage::disk('public')->delete($oldAvatar);
            }
        } else {
            $user->update($validated);
        }

        return response()->json([
            'message' => 'Profil berhasil diperbarui',
            'data' => $this->personResponse($user->fresh()),
        ]);
    }

    public function destroy(Request $request, int $id, FamilyTreeRepairService $repair)
    {
        $request->validate([
            'confirm' => ['required', 'accepted'],
        ]);

        $result = DB::transaction(function () use ($id, $repair) {
            $user = User::query()->lockForUpdate()->findOrFail($id);

            if ($user->marriages()->exists() || $user->childRelations()->exists()) {
                return [
                    'deleted' => false,
                    'message' => 'Anggota masih mempunyai pernikahan atau keturunan. Hapus relasi turunannya terlebih dahulu.',
                ];
            }

            if ($user->marriagesAsSpouse()->exists()) {
                return [
                    'deleted' => false,
                    'message' => 'Data orang masih digunakan sebagai pasangan. Hapus pernikahannya terlebih dahulu.',
                ];
            }

            $avatar = $user->avatar;
            $user->parentChildRelation()->lockForUpdate()->first()?->delete();
            $user->delete();

            $report = $repair->apply();
            if ($report['errors'] !== []) {
                throw ValidationException::withMessages([
                    'family_tree' => 'Penghapusan dibatalkan karena graph tidak dapat dinormalisasi: '.implode(' ', $report['errors']),
                ]);
            }

            return [
                'deleted' => true,
                'avatar' => $avatar,
            ];
        });

        if (! $result['deleted']) {
            return response()->json(['message' => $result['message']], 409);
        }

        if ($result['avatar']) {
            Storage::disk('public')->delete($result['avatar']);
        }

        return response()->json(['message' => 'Anggota keluarga berhasil dihapus']);
    }

    public function updateProfileWithCredential(Request $request)
    {
        $validated = $request->validate([
            'family_tree_id' => ['required', 'string'],
            'credential_nit' => ['nullable', 'required_without:credential_family_tree_id', 'string'],
            'credential_family_tree_id' => ['nullable', 'required_without:credential_nit', 'string'],
            'full_name' => ['sometimes', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'birth_year' => ['nullable', 'digits:4'],
        ]);

        $target = $this->resolveTreeRoot($validated['family_tree_id'], null);
        $credentialNit = $validated['credential_nit'] ?? $validated['credential_family_tree_id'];
        $credential = User::where('legacy_family_tree_id', $credentialNit)->first();

        if (! $target || ! $credential) {
            return response()->json(['message' => 'User atau NIT credential tidak ditemukan'], 404);
        }

        if (! $this->isAncestorOrSelf($credential->user_id, $target->user_id)) {
            return response()->json(['message' => 'Anda tidak memiliki izin untuk mengedit data ini'], 403);
        }

        $updates = collect($validated)->only(['full_name', 'address', 'birth_year'])->all();
        if ($updates !== []) {
            $updates['source'] = 'user_input';
            $updates['verification_status'] = 'unverified';
            $target->update($updates);
        }

        return response()->json([
            'message' => 'Data berhasil diperbarui',
            'data' => $this->personResponse($target->fresh()),
        ]);
    }

    public function searchByFamilyTreeIdOrName(Request $request, FamilyTreeBuilder $builder)
    {
        $keyword = trim((string) $request->query('keyword'));
        if ($keyword === '') {
            throw ValidationException::withMessages(['keyword' => 'Parameter keyword wajib diisi.']);
        }

        $users = User::query()
            ->where('is_family_member', true)
            ->where(function ($query) use ($keyword) {
                $query->where('family_tree_id', 'like', "%{$keyword}%")
                    ->orWhere('legacy_family_tree_id', 'like', "%{$keyword}%")
                    ->orWhere('full_name', 'like', "%{$keyword}%");
            })
            ->orderBy('family_tree_id')
            ->limit(20)
            ->get();

        return response()->json([
            'keyword' => $keyword,
            'results' => $users->map(fn (User $user) => $builder->build($user))->all(),
        ]);
    }

    public function countFamilyMembers(string $identifier)
    {
        $root = $this->resolveTreeRoot($identifier, null);
        if (! $root) {
            return response()->json(['message' => 'ID silsilah atau NIT tidak ditemukan'], 404);
        }

        return response()->json([
            'root_family_tree_id' => $root->family_tree_id,
            'root_nit' => $root->legacy_family_tree_id,
            'root_name' => $root->full_name,
            'root_avatar' => $root->avatar,
            'total_members' => count($this->descendantIds($root->user_id)),
        ]);
    }

    public function getById(int $id)
    {
        return response()->json($this->personResponse(User::findOrFail($id)));
    }

    public function getSingleBySearch(Request $request)
    {
        $validated = $request->validate(['keyword' => ['required', 'string']]);
        $keyword = $validated['keyword'];

        return response()->json(User::query()
            ->where('family_tree_id', $keyword)
            ->orWhere('legacy_family_tree_id', $keyword)
            ->orWhere('full_name', 'like', '%'.$keyword.'%')
            ->limit(50)
            ->get()
            ->map(fn (User $user) => $this->personResponse($user))
            ->all());
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'nit' => ['nullable', 'required_without:family_tree_id', 'string'],
            'family_tree_id' => ['nullable', 'required_without:nit', 'string'],
            'password' => ['required', 'string'],
        ]);
        if (
            isset($validated['nit'], $validated['family_tree_id'])
            && $validated['nit'] !== $validated['family_tree_id']
        ) {
            throw ValidationException::withMessages([
                'family_tree_id' => 'Alias NIT pada payload login harus bernilai sama dengan nit.',
            ]);
        }

        $loginPassword = config('family_tree.login_password');
        if (! is_string($loginPassword) || trim($loginPassword) === '') {
            return response()->json([
                'message' => 'Konfigurasi login belum tersedia',
            ], 503);
        }

        $nit = $validated['nit'] ?? $validated['family_tree_id'];
        $user = User::where('legacy_family_tree_id', $nit)->first();

        if (! $user) {
            return response()->json(['message' => 'NIT tidak ditemukan'], 404);
        }
        if (! hash_equals($loginPassword, $validated['password'])) {
            return response()->json(['message' => 'Password salah'], 401);
        }

        return response()->json([
            'message' => 'Login berhasil',
            'data' => $this->personResponse($user),
        ]);
    }

    public function exportExcel()
    {
        $rows = User::query()
            ->where('is_family_member', true)
            ->orderBy('family_tree_id')
            ->get()
            ->map(fn (User $user) => [
                $user->family_tree_id,
                $user->legacy_family_tree_id,
                $user->level,
                $user->full_name,
                $user->address,
                $user->birth_year,
                $user->source,
                $user->verification_status,
                $user->source_page,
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

        return Excel::download($export, 'silsilah-kh-ibrohim-ghozali.xlsx');
    }

    public function updateChildrenByFamilyTree(Request $request)
    {
        $validated = $request->validate([
            'family_tree_id' => ['required', 'string'],
            'marriage_id' => ['required', 'integer', 'exists:marriages,marriage_id'],
            'children' => ['required', 'array'],
            'children.*.user_id' => ['required', 'integer', 'exists:users,user_id'],
            'children.*.full_name' => ['sometimes', 'string', 'max:255'],
            'children.*.address' => ['nullable', 'string', 'max:255'],
            'children.*.birth_year' => ['nullable', 'digits:4'],
        ]);

        $parent = $this->resolveTreeRoot($validated['family_tree_id'], null);
        if (! $parent) {
            return response()->json(['message' => 'Parent tidak ditemukan'], 404);
        }

        $marriage = Marriage::where('member_id', $parent->user_id)
            ->whereKey($validated['marriage_id'])
            ->firstOrFail();

        DB::transaction(function () use ($validated, $marriage) {
            foreach ($validated['children'] as $childData) {
                $relation = ParentChildRelation::where('marriage_id', $marriage->marriage_id)
                    ->where('child_id', $childData['user_id'])
                    ->firstOrFail();
                $updates = collect($childData)->except('user_id')->all();
                if ($updates !== []) {
                    $updates['source'] = 'user_input';
                    $updates['verification_status'] = 'unverified';
                    $relation->child->update($updates);
                }
            }
        });

        return response()->json(['message' => 'Data anak berhasil diperbarui']);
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

    private function resolveTreeRoot(string $identifier, ?string $identifierType): ?User
    {
        if ($identifierType === 'nit') {
            return User::where('legacy_family_tree_id', $identifier)->first();
        }
        if ($identifierType === 'family_tree_id') {
            return User::where('family_tree_id', $identifier)->first();
        }
        if ($identifierType !== null) {
            throw ValidationException::withMessages([
                'identifier_type' => 'identifier_type harus nit atau family_tree_id.',
            ]);
        }

        $technical = User::where('family_tree_id', $identifier)->first();
        $nit = User::where('legacy_family_tree_id', $identifier)->first();
        if ($technical && $nit && $technical->user_id !== $nit->user_id) {
            throw ValidationException::withMessages([
                'identifier_type' => 'Identifier ambigu. Pilih identifier_type=nit atau family_tree_id.',
            ]);
        }

        return $technical ?? $nit;
    }

    private function descendantIds(int $rootId): array
    {
        $visited = [$rootId => true];
        $frontier = [$rootId];

        while ($frontier !== []) {
            $children = ParentChildRelation::whereIn('parent_id', $frontier)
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

        return array_map('intval', array_keys($visited));
    }

    private function isAncestorOrSelf(int $ancestorId, int $targetId): bool
    {
        $visited = [];
        $current = $targetId;
        while (! isset($visited[$current])) {
            if ($current === $ancestorId) {
                return true;
            }
            $visited[$current] = true;
            $parentId = ParentChildRelation::where('child_id', $current)->value('parent_id');
            if ($parentId === null) {
                return false;
            }
            $current = (int) $parentId;
        }

        return false;
    }

    private function personResponse(User $user): array
    {
        return [
            'user_id' => $user->user_id,
            'family_tree_id' => $user->family_tree_id,
            'nit' => $user->legacy_family_tree_id,
            'level' => $user->level,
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

    private function resolveNitAlias(array $validated): ?string
    {
        if (
            isset($validated['nit'], $validated['legacy_family_tree_id'])
            && $validated['nit'] !== $validated['legacy_family_tree_id']
        ) {
            throw ValidationException::withMessages([
                'legacy_family_tree_id' => 'legacy_family_tree_id harus sama dengan nit ketika keduanya dikirim.',
            ]);
        }

        return $validated['nit'] ?? $validated['legacy_family_tree_id'] ?? null;
    }

    private function storeAvatar(Request $request): ?string
    {
        return $request->hasFile('avatar')
            ? $request->file('avatar')->store('avatars', 'public')
            : null;
    }
}
