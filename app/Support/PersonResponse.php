<?php

namespace App\Support;

use App\Models\User;

class PersonResponse
{
    public function present(User $person): array
    {
        return [
            'user_id' => (int) $person->getKey(),
            'family_tree_id' => $person->family_tree_id,
            'nit' => $person->legacy_family_tree_id,
            'level' => $person->level === null ? null : (int) $person->level,
            'full_name' => $person->full_name,
            'address' => $person->address,
            'birth_year' => $person->birth_year,
            'avatar' => $person->avatar,
            'avatar_url' => $person->avatar_url,
            'source' => $person->source,
            'source_page' => $person->source_page,
            'source_notes' => $person->source_notes,
            'verification_status' => $person->verification_status,
        ];
    }

    public function presentNullable(?User $person): ?array
    {
        return $person === null ? null : $this->present($person);
    }
}
