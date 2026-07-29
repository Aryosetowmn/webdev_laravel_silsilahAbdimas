<?php

namespace App\Http\Requests;

use App\Enums\ParentChildRelationshipType;
use App\Enums\PersonGender;
use App\Models\User;
use App\Services\FamilyAccessService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreChildRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $parent = User::findOrFail((int) $this->route('parentId'));

        if (! $actor instanceof User) {
            return false;
        }

        app(FamilyAccessService::class)->authorize($actor, $parent);

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('relationship_type') || $this->input('relationship_type') === null) {
            $this->merge([
                'relationship_type' => ParentChildRelationshipType::BIOLOGICAL->value,
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'relationship_type' => ['nullable', new Enum(ParentChildRelationshipType::class)],
            'marriage_id' => [
                'nullable',
                'integer',
            ],
            'full_name' => ['required', 'string', 'max:255'],
            'gender' => ['nullable', new Enum(PersonGender::class)],
            'address' => ['nullable', 'string', 'max:255'],
            'birth_year' => ['nullable', 'digits:4'],
            'nit' => ['nullable', 'string'],
            'legacy_family_tree_id' => ['nullable', 'string'],
            'family_tree_id' => ['missing'],
            'avatar' => ['missing'],
            'user_id' => ['missing'],
            'member_id' => ['missing'],
            'actor_id' => ['missing'],
            'authenticated_member_id' => ['missing'],
            'parent_id' => ['missing'],
            'parent_marriage_id' => ['missing'],
            'level' => ['missing'],
            'lineage_order' => ['missing'],
            'child_order' => ['missing'],
            'marriage_order' => ['missing'],
            'member_role' => ['missing'],
            'spouse_role' => ['missing'],
            'family_head_user_id' => ['missing'],
            'family_head_position' => ['missing'],
            'relation_id' => ['missing'],
        ];
    }
}
