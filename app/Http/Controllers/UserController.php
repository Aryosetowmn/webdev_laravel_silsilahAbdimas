<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Spouse;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class UserController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'family_tree_id' => 'required|unique:users',
            'full_name' => 'required|string',
            'address' => 'nullable|string',
            'birth_year' => 'nullable|string',
            'parent_id' => 'nullable|string',
            'avatar' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:1024',
        ]);

        if ($request->hasFile('avatar')) {
            $path = $request->file('avatar')->store('avatars', 'public');
            $validated['avatar'] = $path;
        }

        $user = User::create($validated);

        return response()->json([
            'message' => 'User berhasil dibuat!',
            'data' => $user
        ]);
    }

    public function addChild(Request $request)
    {
        $request->validate([
            'parent_id' => 'required|exists:users,user_id',
            'full_name' => 'required|string|max:255',
            'address' => 'nullable|string|max:255',
            'birth_year' => 'nullable|string',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:1024',
        ]);

        $parent = User::find($request->parent_id);

        if (!$parent) {
            return response()->json(['message' => 'Parent not found'], 404);
        }

        $parentTree = $parent->family_tree_id;

        $children = User::where('family_tree_id', 'like', $parentTree . '.%')->get();

        $lastChildNumber = 0;
        foreach ($children as $child) {
            $parts = explode('.', $child->family_tree_id);
            $lastPart = end($parts);
            if (is_numeric($lastPart) && $lastPart > $lastChildNumber) {
                $lastChildNumber = $lastPart;
            }
        }

        $newTreeId = $parentTree . '.' . ($lastChildNumber + 1);

        $avatarPath = null;
        if ($request->hasFile('avatar')) {
            $avatarPath = $request->file('avatar')->store('avatars', 'public');
        }

        $child = User::create([
            'parent_id' => $parent->user_id,
            'family_tree_id' => $newTreeId,
            'full_name' => $request->full_name,
            'address' => $request->address,
            'birth_year' => $request->birth_year,
            'avatar' => $avatarPath,
        ]);

        return response()->json([
            'message' => 'Anak baru berhasil ditambahkan',
            'data' => $child
        ]);
    }

    public function getByTree($family_tree_id)
    {
        $user = User::where('family_tree_id', $family_tree_id)->first();

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        $userWithRelations = $this->loadChildrenAndSpouseRecursive($user);

        return response()->json($userWithRelations);
    }

    public function updateProfile(Request $request, $id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json(['message' => 'User tidak ditemukan'], 404);
        }

        $validated = $request->validate([
            'full_name' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:255',
            'birth_year' => 'nullable|string|max:10',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        if ($request->hasFile('avatar')) {

            if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
                Storage::disk('public')->delete($user->avatar);
            }

            $path = $request->file('avatar')->store('avatars', 'public');
            $validated['avatar'] = $path;
        }

        $user->update($validated);

        return response()->json([
            'message' => 'Profil berhasil diperbarui',
            'data' => $user
        ]);
    }

    public function updateProfileWithCredential(Request $request)
    {
        $request->validate([
            'family_tree_id' => 'required|string',
            'credential_family_tree_id' => 'required|string'
        ]);

        $targetTreeId = $request->family_tree_id;
        $credentialTreeId = $request->credential_family_tree_id;

        $user = User::where('family_tree_id', $targetTreeId)->first();
        if (!$user) {
            return response()->json(['message' => 'User dengan family_tree_id tersebut tidak ditemukan'], 404);
        }

        $isSelf = $targetTreeId === $credentialTreeId;
        $isAncestor = str_starts_with($targetTreeId, $credentialTreeId . '.');

        if (!$isSelf && !$isAncestor) {
            return response()->json(['message' => 'Anda tidak memiliki izin untuk mengedit data ini'], 403);
        }

        $updates = $request->except(['family_tree_id', 'credential_family_tree_id']);

        $user->update($updates);

        return response()->json([
            'message' => 'Data berhasil diperbarui',
            'data' => $user
        ]);
    }

    public function searchByFamilyTreeIdOrName(Request $request)
    {
        $keyword = $request->query('keyword');

        if (!$keyword) {
            return response()->json(['message' => 'Parameter keyword wajib diisi'], 400);
        }

        $users = User::where('family_tree_id', 'like', '%' . $keyword . '%')
            ->orWhere('full_name', 'like', '%' . $keyword . '%')
            ->get();

        if ($users->isEmpty()) {
            return response()->json(['message' => 'Tidak ada user ditemukan'], 404);
        }

        $results = [];
        foreach ($users as $user) {
            $results[] = $this->loadChildrenAndSpouseRecursive($user);
        }

        return response()->json([
            'keyword' => $keyword,
            'results' => $results
        ]);
    }

    public function countFamilyMembers($rootId)
    {
        $mainUser = User::where('family_tree_id', $rootId)->first();

        if (!$mainUser) {
            return response()->json(['message' => 'Family tree ID tidak ditemukan'], 404);
        }

        $count = User::where('family_tree_id', 'like', $rootId . '%')->count();

        return response()->json([
            'root_family_tree_id' => $rootId,
            'root_name' => $mainUser->full_name,
            'root_avatar' => $mainUser->avatar,
            'total_members' => $count,
        ]);
    }


    private function loadChildrenAndSpouseRecursive($user)
    {
        $children = User::where('parent_id', $user->user_id)->get();

        $childrenWithDescendants = [];
        foreach ($children as $child) {
            $childrenWithDescendants[] = $this->loadChildrenAndSpouseRecursive($child);
        }

        $spouses = Spouse::where('primary_child_id', $user->user_id)
            ->orWhere('related_user_id', $user->user_id)
            ->get();

        $spouseList = [];

        foreach ($spouses as $spouse) {
            $spouseUserId = $spouse->primary_child_id == $user->user_id
                ? $spouse->related_user_id
                : $spouse->primary_child_id;

            $spouseUser = User::find($spouseUserId);

            if ($spouseUser) {
                $spouseList[] = [
                    'user_id' => $spouseUser->user_id,
                    'full_name' => $spouseUser->full_name,
                    'address' => $spouseUser->address,
                    'birth_year' => $spouseUser->birth_year,
                ];
            }
        }

        return [
            'user_id' => $user->user_id,
            'family_tree_id' => $user->family_tree_id,
            'full_name' => $user->full_name,
            'address' => $user->address,
            'birth_year' => $user->birth_year,
            'spouse' => $spouseList,
            'children' => $childrenWithDescendants,
        ];
    }

    public function getById($id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json(['message' => 'User tidak ditemukan'], 404);
        }

        return response()->json([
            'user_id' => $user->user_id,
            'family_tree_id' => $user->family_tree_id,
            'full_name' => $user->full_name,
            'address' => $user->address,
            'birth_year' => $user->birth_year,
            'avatar' => $user->avatar,
            'parent_id' => $user->parent_id,
        ]);
    }

    public function getSingleBySearch(Request $request)
    {
        $keyword = $request->query('keyword');

        $users = User::where('family_tree_id', $keyword)
            ->orWhere('full_name', 'LIKE', "%{$keyword}%")
            ->get();
        return $users;
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'family_tree_id' => 'required|string',
            'password' => 'required|string'
        ]);

        $user = User::where('family_tree_id', $validated['family_tree_id'])
            ->first();

        if (!$user) {
            return response()->json(['message' => 'Silsilah ID tidak ditemukan'], 404);
        }

        if ($validated['password'] !== "2025") {
            return response()->json(['message' => 'Password salah'], 401);
        }

        return response()->json([
            'message' => 'Login berhasil',
            'data' => $user
        ]);
    }

    public function storeWithoutTree(Request $request)
    {
        $validated = $request->validate([
            'family_tree_id' => 'nullable',
            'full_name' => 'required|string',
            'address' => 'nullable|string',
            'birth_year' => 'nullable|string',
            'parent_id' => 'nullable|string',
            'avatar' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:1024',
        ]);

        if ($request->hasFile('avatar')) {
            $path = $request->file('avatar')->store('avatars', 'public');
            $validated['avatar'] = $path;
        }

        $user = User::create($validated);

        return response()->json([
            'message' => 'User berhasil dibuat tanpa family tree wajib!',
            'data' => $user
        ]);
    }

    public function exportExcel()
    {
        $users = User::all(['user_id', 'family_tree_id', 'full_name', 'address', 'birth_year']);

        $dataArray = $users->map(function ($user) {
            return [
                'User ID' => $user->user_id,
                'Family Tree ID' => $user->family_tree_id,
                'Full Name' => $user->full_name,
                'Address' => $user->address,
                'Birth Year' => $user->birth_year,
            ];
        })->toArray();

        $export = new class ($dataArray) implements FromArray, WithHeadings {
            protected $data;
            public function __construct(array $data)
            {
                $this->data = $data;
            }
            public function array(): array
            {
                return $this->data;
            }
            public function headings(): array
            {
                return ['User ID', 'Family Tree ID', 'Full Name', 'Address', 'Birth Year'];
            }
        };

        $fileName = 'users_export_' . now()->format('Y-m-d_His') . '.xlsx';
        return Excel::download($export, $fileName);
    }
}