<?php

namespace App\Http\Requests;

use App\Enums\MarriageRole;
use App\Enums\MarriageStatus;
use App\Enums\PersonGender;
use App\Models\User;
use App\Services\FamilyAccessService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreMarriageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if (! $actor instanceof User) {
            return false;
        }

        $member = User::findOrFail((int) $this->route('memberId'));
        app(FamilyAccessService::class)->authorize($actor, $member);

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('member_role') || $this->input('member_role') === null) {
            $memberId = (int) $this->route('memberId');
            $member = User::find($memberId);
            $gender = $member?->gender;

            $role = match ($gender?->value ?? $gender) {
                PersonGender::FEMALE->value, PersonGender::FEMALE => MarriageRole::WIFE->value,
                default => MarriageRole::HUSBAND->value,
            };

            $this->merge([
                'member_role' => $role,
            ]);
        }

        if (! $this->has('status') || $this->input('status') === null) {
            $this->merge([
                'status' => MarriageStatus::MARRIED->value,
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'member_role' => ['nullable', new Enum(MarriageRole::class)],
            'status' => ['nullable', new Enum(MarriageStatus::class)],
            'spouse_role' => ['missing'],
            'spouse_unknown' => ['sometimes', 'boolean'],
            'spouse' => ['nullable', 'array'],
            'spouse.full_name' => ['nullable', 'string', 'max:255'],
            'spouse.gender' => ['nullable', new Enum(PersonGender::class)],
            'spouse.address' => ['nullable', 'string', 'max:255'],
            'spouse.birth_year' => ['nullable', 'digits:4'],
            'spouse.nit' => ['nullable', 'string'],
            'spouse.nit' => ['nullable', 'string'],
            'spouse.family_tree_id' => ['missing'],
            'spouse.level' => ['missing'],
            'spouse.avatar' => ['missing'],
            'spouse.remove_avatar' => ['missing'],
            'member_id' => ['missing'],
            'person_user_id' => ['missing'],
            'primary_child_id' => ['missing'],
            'user_id' => ['missing'],
            'actor_id' => ['missing'],
            'authenticated_member_id' => ['missing'],
            'spouse_id' => ['missing'],
            'spouse_user_id' => ['missing'],
            'related_user_id' => ['missing'],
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
