<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class FamilyAvatarApiTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    private const PUBLIC_STORAGE_URL = 'https://api.example.test/storage';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'filesystems.disks.public.url' => self::PUBLIC_STORAGE_URL,
        ]);
        Storage::fake('public', [
            'url' => self::PUBLIC_STORAGE_URL,
        ]);
    }

    public function test_authenticated_profile_accepts_supported_avatar_formats_up_to_five_megabytes(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-SELF-AVATAR-FORMATS',
            'full_name' => 'ANGGOTA PEMILIK AVATAR',
        ]);
        $this->authenticateAs($member);

        $previousPath = null;
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $extension) {
            $response = $this->withHeader('Accept', 'application/json')
                ->post('/api/profile', [
                    '_method' => 'PATCH',
                    'avatar' => $this->fakeAvatar("profile.{$extension}", 5120),
                ])
                ->assertOk()
                ->assertJsonPath('data.user_id', $member->user_id);

            $path = $response->json('data.avatar');

            $this->assertIsString($path);
            $this->assertStringStartsWith('avatars/', $path);
            $response->assertJsonPath('data.avatar_url', $this->avatarUrl($path));
            Storage::disk('public')->assertExists($path);
            if ($previousPath !== null) {
                Storage::disk('public')->assertMissing($previousPath);
            }

            $this->assertDatabaseHas('users', [
                'user_id' => $member->user_id,
                'avatar' => $path,
            ]);
            $previousPath = $path;
        }

        $this->assertCount(1, Storage::disk('public')->allFiles('avatars'));
    }

    public function test_authenticated_profile_accepts_direct_post_without_method_spoofing(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-SELF-AVATAR-DIRECT-POST',
            'full_name' => 'ANGGOTA DIRECT POST',
        ]);
        $this->authenticateAs($member);

        $response = $this->withHeader('Accept', 'application/json')
            ->post('/api/profile', [
                'avatar' => $this->fakeAvatar('profile.png', 1024),
            ])
            ->assertOk()
            ->assertJsonPath('data.user_id', $member->user_id);

        $path = $response->json('data.avatar');
        $this->assertIsString($path);
        $this->assertStringStartsWith('avatars/', $path);
        $response->assertJsonPath('data.avatar_url', $this->avatarUrl($path));
        Storage::disk('public')->assertExists($path);
    }

    public function test_authenticated_profile_rejects_oversized_and_unsupported_avatar_files(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-SELF-AVATAR-INVALID',
        ]);
        $this->authenticateAs($member);

        $this->withHeader('Accept', 'application/json')
            ->post('/api/profile', [
                '_method' => 'PATCH',
                'avatar' => $this->fakeAvatar('too-large.jpg', 5121),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        $this->withHeader('Accept', 'application/json')
            ->post('/api/profile', [
                '_method' => 'PATCH',
                'avatar' => $this->fakeAvatar('unsupported.gif'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        $this->assertDatabaseHas('users', [
            'user_id' => $member->user_id,
            'avatar' => null,
        ]);
        $this->assertSame([], Storage::disk('public')->allFiles('avatars'));
    }

    public function test_profile_avatar_can_be_replaced_preserved_when_omitted_and_removed_with_null(): void
    {
        $oldPath = 'avatars/profile-old.jpg';
        Storage::disk('public')->put($oldPath, 'old-avatar');
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-SELF-AVATAR-LIFECYCLE',
            'full_name' => 'ANGGOTA DENGAN AVATAR',
            'avatar' => $oldPath,
        ]);
        $this->authenticateAs($member);

        $replace = $this->withHeader('Accept', 'application/json')
            ->post('/api/profile', [
                '_method' => 'PATCH',
                'avatar' => $this->fakeAvatar('profile-new.webp'),
            ])
            ->assertOk();

        $newPath = $replace->json('data.avatar');
        $this->assertIsString($newPath);
        $this->assertNotSame($oldPath, $newPath);
        $replace->assertJsonPath('data.avatar_url', $this->avatarUrl($newPath));
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);

        $this->patchJson('/api/profile', [
            'full_name' => 'ANGGOTA DENGAN AVATAR REVISI',
        ])
            ->assertOk()
            ->assertJsonPath('data.full_name', 'ANGGOTA DENGAN AVATAR REVISI')
            ->assertJsonPath('data.avatar', $newPath)
            ->assertJsonPath('data.avatar_url', $this->avatarUrl($newPath));
        Storage::disk('public')->assertExists($newPath);

        $this->patchJson('/api/profile', ['avatar' => null])
            ->assertOk()
            ->assertJsonPath('data.avatar', null)
            ->assertJsonPath('data.avatar_url', null);

        Storage::disk('public')->assertMissing($newPath);
        $this->assertDatabaseHas('users', [
            'user_id' => $member->user_id,
            'avatar' => null,
        ]);
    }

    public function test_family_child_member_and_spouse_mutations_reject_avatar_key_even_when_null(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-PARENT-AVATAR-DILARANG',
            'level' => 1,
            'full_name' => 'PARENT AVATAR DILARANG',
        ]);
        $spouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'nit' => null,
            'level' => 1,
            'is_family_member' => false,
            'full_name' => 'PASANGAN AVATAR DILARANG',
        ]);
        $marriage = $this->createMarriageFixture($parent, $spouse, 1);
        $this->authenticateAs($parent);

        $this->postJson('/api/family-members/'.$parent->user_id.'/children', [
            'marriage_id' => $marriage->marriage_id,
            'nit' => 'NIT-CHILD-AVATAR-DILARANG',
            'full_name' => 'ANAK AVATAR DILARANG',
            'avatar' => null,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');
        $this->assertDatabaseMissing('users', [
            'nit' => 'NIT-CHILD-AVATAR-DILARANG',
        ]);

        $this->patchJson('/api/family-members/'.$parent->user_id, [
            'avatar' => null,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        $this->postJson('/api/family-members/'.$parent->user_id.'/marriages', [
            'member_role' => 'husband',
            'spouse' => [
                'full_name' => 'PASANGAN BARU AVATAR DILARANG',
                'avatar' => null,
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('spouse.avatar');

        $this->patchJson('/api/marriages/'.$marriage->marriage_id, [
            'spouse' => ['avatar' => null],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('spouse.avatar');

        $this->assertDatabaseHas('users', [
            'user_id' => $parent->user_id,
            'avatar' => null,
        ]);
        $this->assertSame([], Storage::disk('public')->allFiles('avatars'));
    }

    public function test_family_member_update_rejects_an_avatar_file_outside_the_self_profile_endpoint(): void
    {
        $target = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-TARGET-AVATAR-FILE-DILARANG',
            'avatar' => null,
        ]);
        $this->authenticateAs($target);

        $this->withHeader('Accept', 'application/json')
            ->patch('/api/family-members/'.$target->user_id, [
                'avatar' => $this->fakeAvatar('forbidden.png'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        $this->assertDatabaseHas('users', [
            'user_id' => $target->user_id,
            'avatar' => null,
        ]);
        $this->assertSame([], Storage::disk('public')->allFiles('avatars'));
    }

    public function test_tree_returns_avatar_paths_and_public_urls_for_member_child_and_spouse(): void
    {
        $rootPath = 'avatars/tree-root.jpg';
        $spousePath = 'avatars/tree-spouse.webp';
        $childPath = 'avatars/tree-child.png';
        foreach ([$rootPath, $spousePath, $childPath] as $path) {
            Storage::disk('public')->put($path, 'synthetic-avatar');
        }

        $root = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-TREE-ROOT-AVATAR',
            'level' => 1,
            'full_name' => 'ROOT TREE AVATAR',
            'avatar' => $rootPath,
        ]);
        $spouse = $this->createPersonFixture([
            'family_tree_id' => null,
            'nit' => null,
            'level' => null,
            'is_family_member' => false,
            'full_name' => 'PASANGAN TREE AVATAR',
            'avatar' => $spousePath,
        ]);
        $marriage = $this->createMarriageFixture($root, $spouse, 1);
        $child = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'nit' => 'NIT-TREE-CHILD-AVATAR',
            'level' => 2,
            'full_name' => 'ANAK TREE AVATAR',
            'avatar' => $childPath,
        ]);
        $this->createParentChildRelationFixture($root, $child, $marriage, 1);
        $this->authenticateAs($root);

        $this->getJson('/api/family-tree')
            ->assertOk()
            ->assertJsonPath('data.avatar', $rootPath)
            ->assertJsonPath('data.avatar_url', $this->avatarUrl($rootPath))
            ->assertJsonPath('data.marriages.0.spouse.avatar', $spousePath)
            ->assertJsonPath('data.marriages.0.spouse.avatar_url', $this->avatarUrl($spousePath))
            ->assertJsonPath('data.marriages.0.children.0.avatar', $childPath)
            ->assertJsonPath('data.marriages.0.children.0.avatar_url', $this->avatarUrl($childPath));
    }

    public function test_deleting_a_leaf_member_removes_its_existing_avatar_while_a_blocked_delete_keeps_it(): void
    {
        $leafPath = 'avatars/leaf.jpg';
        Storage::disk('public')->put($leafPath, 'leaf-avatar');
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-LEAF-PARENT',
        ]);
        $parentMarriage = $this->createMarriageFixture(
            $parent,
            $this->createPersonFixture([
                'family_tree_id' => '1.0.1',
                'nit' => null,
                'is_family_member' => false,
            ]),
            1
        );
        $leaf = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'nit' => 'NIT-LEAF-AVATAR',
            'level' => 2,
            'avatar' => $leafPath,
        ]);
        $this->createParentChildRelationFixture($parent, $leaf, $parentMarriage, 1);
        $this->authenticateAs($parent);

        $this->deleteJson('/api/family-members/'.$leaf->user_id.'?confirm=true')
            ->assertOk();

        $this->assertDatabaseMissing('users', ['user_id' => $leaf->user_id]);
        Storage::disk('public')->assertMissing($leafPath);

        $blockedPath = 'avatars/blocked.jpg';
        Storage::disk('public')->put($blockedPath, 'blocked-avatar');
        $blocked = $this->createPersonFixture([
            'family_tree_id' => '2',
            'nit' => 'NIT-BLOCKED-AVATAR',
            'avatar' => $blockedPath,
        ]);
        $blockedSpouse = $this->createPersonFixture([
            'family_tree_id' => '2.0.1',
            'nit' => null,
            'is_family_member' => false,
            'full_name' => 'PASANGAN DELETE DIBLOKIR',
        ]);
        $this->createMarriageFixture($blocked, $blockedSpouse, 1);
        $this->authenticateAs($blocked);

        $this->deleteJson('/api/family-members/'.$blocked->user_id.'?confirm=true')
            ->assertConflict();

        $this->assertDatabaseHas('users', ['user_id' => $blocked->user_id]);
        Storage::disk('public')->assertExists($blockedPath);
    }

    public function test_deleting_a_childless_marriage_removes_the_external_spouse_existing_avatar(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-MARRIAGE-DELETE-AVATAR',
            'level' => 1,
        ]);
        $spousePath = 'avatars/spouse-before-delete.webp';
        Storage::disk('public')->put($spousePath, 'spouse-avatar');
        $spouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'nit' => null,
            'level' => 1,
            'is_family_member' => false,
            'full_name' => 'PASANGAN DIHAPUS',
            'avatar' => $spousePath,
        ]);
        $marriage = $this->createMarriageFixture($member, $spouse, 1);
        $this->authenticateAs($member);

        $this->deleteJson('/api/marriages/'.$marriage->marriage_id)
            ->assertOk();

        $this->assertDatabaseMissing('users', ['user_id' => $spouse->user_id]);
        $this->assertDatabaseMissing('marriages', ['marriage_id' => $marriage->marriage_id]);
        Storage::disk('public')->assertMissing($spousePath);
    }

    public function test_storage_route_serves_existing_public_storage_files_and_aborts_when_missing(): void
    {
        $testPath = storage_path('app/public/avatars');
        if (! is_dir($testPath)) {
            mkdir($testPath, 0755, true);
        }
        $file = $testPath.'/route-test.txt';
        file_put_contents($file, 'avatar-test-content');

        try {
            $this->get('/storage/avatars/route-test.txt')
                ->assertOk();

            $this->get('/storage/avatars/non-existent-file-12345.jpg')
                ->assertNotFound();
        } finally {
            if (file_exists($file)) {
                unlink($file);
            }
        }
    }

    private function fakeAvatar(string $name, int $kilobytes = 32): UploadedFile
    {
        return UploadedFile::fake()->image($name)->size($kilobytes);
    }

    private function avatarUrl(string $path): string
    {
        return self::PUBLIC_STORAGE_URL.'/'.$path;
    }
}
