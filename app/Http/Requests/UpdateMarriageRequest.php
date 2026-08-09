<?php

namespace App\Http\Requests;

use App\Enums\MarriageRole;
use App\Enums\MarriageStatus;
use App\Enums\PersonGender;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class UpdateMarriageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'member_role' => ['sometimes', 'required', new Enum(MarriageRole::class)],
            'status' => ['sometimes', 'nullable', new Enum(MarriageStatus::class)],
            'spouse_role' => ['missing'],
            'spouse' => ['sometimes', 'nullable', 'array:full_name,gender,address,birth_year'],
            'spouse.full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'spouse.gender' => ['sometimes', 'nullable', new Enum(PersonGender::class)],
            'spouse.address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'spouse.birth_year' => ['sometimes', 'nullable', 'digits:4'],
            'spouse.avatar' => ['missing'],
            'spouse.remove_avatar' => ['missing'],
            'spouse.nit' => ['missing'],
            'spouse.nit' => ['missing'],
            'spouse.family_tree_id' => ['missing'],
            'spouse.level' => ['missing'],
            'spouse.is_family_member' => ['missing'],
            'spouse.parent_id' => ['missing'],
            'spouse.parent_marriage_id' => ['missing'],
            'spouse.child_order' => ['missing'],
            'spouse_unknown' => ['missing'],
            'spouse_id' => ['missing'],
            'member_id' => ['missing'],
            'person_user_id' => ['missing'],
            'primary_child_id' => ['missing'],
            'spouse_user_id' => ['missing'],
            'related_user_id' => ['missing'],
            'user_id' => ['missing'],
            'actor_id' => ['missing'],
            'authenticated_member_id' => ['missing'],
            'marriage_id' => ['missing'],
            'marriage_order' => ['missing'],
            'family_tree_id' => ['missing'],
            'level' => ['missing'],
            'family_head_user_id' => ['missing'],
            'family_head_position' => ['missing'],
            'is_role_classified' => ['missing'],
            'relationship_type' => ['missing'],
            'is_biological' => ['missing'],
            'isBiological' => ['missing'],
            'lineage_order' => ['missing'],
            'child_order' => ['missing'],
            'relation_id' => ['missing'],
        ];
    }
}
