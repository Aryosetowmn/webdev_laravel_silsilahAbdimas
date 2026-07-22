<?php

namespace App\Http\Controllers;

use App\Enums\PersonGender;
use App\Models\User;
use App\Services\AvatarStorageService;
use App\Services\MarriageRoleService;
use App\Support\PersonResponse;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProfileController extends Controller
{
    public function __construct(
        private readonly AvatarStorageService $avatars,
        private readonly PersonResponse $people,
        private readonly MarriageRoleService $marriageRoles
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $member */
        $member = $request->user();

        return response()->json([
            'message' => 'Profil anggota yang sedang login.',
            'data' => $this->people->present($member),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        /** @var User $member */
        $member = $request->user();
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
            'avatar' => $this->avatars->validationRules(),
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

        $factualFields = collect($validated)
            ->only(['full_name', 'gender', 'address', 'birth_year'])
            ->all();
        $hasAvatarChange = $request->hasFile('avatar') || $request->exists('avatar');

        if ($factualFields === [] && ! $hasAvatarChange) {
            throw ValidationException::withMessages([
                'profile' => 'Kirim minimal satu data profil atau avatar untuk diperbarui.',
            ]);
        }

        if ($factualFields !== []) {
            $validated['source'] = 'user_input';
            $validated['verification_status'] = 'unverified';
        }

        $member = $this->applyUpdate($member, $validated, $request);

        return response()->json([
            'message' => 'Profil berhasil diperbarui.',
            'data' => $this->people->present($member),
        ]);
    }

    private function applyUpdate(User $member, array $validated, Request $request): User
    {
        $newAvatar = null;
        $removeAvatar = ! $request->hasFile('avatar')
            && $request->exists('avatar')
            && ($validated['avatar'] ?? null) === null;

        try {
            if ($request->hasFile('avatar')) {
                $newAvatar = $this->avatars->store($request->file('avatar'));
                $validated['avatar'] = $newAvatar;
            } elseif ($removeAvatar) {
                $validated['avatar'] = null;
            }

            $result = DB::transaction(function () use ($member, $validated) {
                $lockedMember = User::query()
                    ->lockForUpdate()
                    ->findOrFail($member->getKey());
                $oldAvatar = $lockedMember->avatar;

                if (array_key_exists('gender', $validated)) {
                    $this->assertGenderUpdateCompatible(
                        $lockedMember,
                        $validated['gender']
                    );
                }

                $lockedMember->update($validated);

                return [
                    'member' => $lockedMember->fresh(),
                    'old_avatar' => $oldAvatar,
                ];
            });
        } catch (Throwable $exception) {
            $this->avatars->delete($newAvatar);

            throw $exception;
        }

        if (($newAvatar !== null || $removeAvatar) && $result['old_avatar'] !== $newAvatar) {
            $this->avatars->delete($result['old_avatar']);
        }

        return $result['member'];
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
