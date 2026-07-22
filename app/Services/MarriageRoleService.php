<?php

namespace App\Services;

use App\Enums\MarriageRole;
use App\Enums\PersonGender;
use App\Models\Marriage;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Builder;

class MarriageRoleService
{
    public function complementaryRole(MarriageRole $role): MarriageRole
    {
        return $role->opposite();
    }

    public function queryForParticipant(User|int $participant): Builder
    {
        return Marriage::query()->forParticipant($this->participantId($participant));
    }

    public function queryForParticipantRole(
        User|int $participant,
        MarriageRole $role
    ): Builder {
        return Marriage::query()->forParticipantRole(
            $this->participantId($participant),
            $role
        );
    }

    public function queryUnclassifiedForParticipant(User|int $participant): Builder
    {
        $participantId = $this->participantId($participant);

        return $this->queryForParticipant($participantId)
            ->where(function (Builder $unclassified): void {
                $unclassified->whereNull('member_role')
                    ->orWhereNull('spouse_role')
                    ->orWhereNotIn('member_role', MarriageRole::values())
                    ->orWhereNotIn('spouse_role', MarriageRole::values())
                    ->orWhereColumn('member_role', 'spouse_role');
            });
    }

    public function assertGenderMatchesRole(User $person, MarriageRole $role): void
    {
        $gender = $person->gender;
        if ($gender === null) {
            return;
        }

        $contradictsRole = ($gender === PersonGender::MALE && $role === MarriageRole::WIFE)
            || ($gender === PersonGender::FEMALE && $role === MarriageRole::HUSBAND);
        if ($contradictsRole) {
            throw new DomainException(
                "Gender user {$person->getKey()} tidak sesuai dengan role {$role->value}."
            );
        }
    }

    /**
     * Ensure a proposed gender does not contradict any classified marriage.
     *
     * Passing null explicitly represents clearing/keeping gender unknown and
     * is always valid. When the second argument is omitted, the person's
     * current gender is validated instead.
     */
    public function assertGenderCompatibleWithClassifiedMarriages(
        User $person,
        ?PersonGender $proposedGender = null
    ): void {
        $gender = func_num_args() >= 2 ? $proposedGender : $person->gender;
        if ($gender === null) {
            return;
        }

        $incompatibleRole = $gender === PersonGender::MALE
            ? MarriageRole::WIFE
            : MarriageRole::HUSBAND;

        $hasContradiction = $this->queryForParticipantRole($person, $incompatibleRole)
            ->where(function (Builder $classified): void {
                $classified
                    ->where(function (Builder $husbandMember): void {
                        $husbandMember
                            ->where('member_role', MarriageRole::HUSBAND->value)
                            ->where('spouse_role', MarriageRole::WIFE->value);
                    })
                    ->orWhere(function (Builder $wifeMember): void {
                        $wifeMember
                            ->where('member_role', MarriageRole::WIFE->value)
                            ->where('spouse_role', MarriageRole::HUSBAND->value);
                    });
            })
            ->lockForUpdate()
            ->exists();

        if ($hasContradiction) {
            throw new DomainException(
                "Gender {$gender->value} user {$person->getKey()} tidak sesuai dengan "
                ."role {$incompatibleRole->value} pada marriage terklasifikasi."
            );
        }
    }

    public function assertComplementaryRoles(
        ?MarriageRole $memberRole,
        ?MarriageRole $spouseRole
    ): void {
        if ($memberRole === null || $spouseRole === null) {
            throw new DomainException('Role member dan spouse wajib diklasifikasikan.');
        }

        if ($spouseRole !== $memberRole->opposite()) {
            throw new DomainException('Role member dan spouse wajib saling melengkapi.');
        }
    }

    public function assertMarriageClassified(Marriage $marriage): void
    {
        $this->assertComplementaryRoles($marriage->member_role, $marriage->spouse_role);

        $member = $marriage->relationLoaded('member')
            ? $marriage->member
            : $marriage->member()->first();
        if (! $member instanceof User) {
            throw new DomainException("Member marriage {$marriage->getKey()} tidak tersedia.");
        }
        $this->assertGenderMatchesRole($member, $marriage->member_role);

        if ($marriage->spouse_id === null) {
            return;
        }

        $spouse = $marriage->relationLoaded('spouse')
            ? $marriage->spouse
            : $marriage->spouse()->first();
        if (! $spouse instanceof User) {
            throw new DomainException("Spouse marriage {$marriage->getKey()} tidak tersedia.");
        }
        $this->assertGenderMatchesRole($spouse, $marriage->spouse_role);
        $this->assertDistinctParticipants($member, $spouse);
    }

    public function assertParticipantHasNoUnclassifiedMarriage(
        User|int $participant,
        Marriage|int|null $ignore = null
    ): void {
        $query = $this->queryUnclassifiedForParticipant($participant);
        $this->ignoreMarriage($query, $ignore);

        if ($query->lockForUpdate()->exists()) {
            throw new DomainException(
                'Participant masih mempunyai marriage dengan role yang belum diklasifikasikan.'
            );
        }
    }

    public function assertWifeHasNoOtherHusband(
        User $wife,
        Marriage|int|null $ignore = null,
        bool $allowOtherUnclassifiedMarriages = false
    ): void {
        $this->assertGenderMatchesRole($wife, MarriageRole::WIFE);
        if (! $allowOtherUnclassifiedMarriages) {
            $this->assertParticipantHasNoUnclassifiedMarriage($wife, $ignore);
        }

        $query = $this->queryForParticipantRole($wife, MarriageRole::WIFE);
        $this->ignoreMarriage($query, $ignore);
        if ($query->lockForUpdate()->exists()) {
            throw new DomainException(
                "Wife user {$wife->getKey()} sudah mempunyai husband."
            );
        }
    }

    /**
     * Validate an explicit manual classification of one legacy marriage.
     *
     * Other unclassified rows are deliberately allowed here so curation can
     * proceed one marriage at a time. Normal runtime creation remains strict
     * through assertAssignment().
     */
    public function assertClassification(
        User $member,
        ?User $spouse,
        MarriageRole $memberRole,
        MarriageRole $spouseRole,
        Marriage|int $ignore
    ): void {
        $this->assertComplementaryRoles($memberRole, $spouseRole);
        $this->assertGenderMatchesRole($member, $memberRole);

        if ($spouse !== null) {
            $this->assertGenderMatchesRole($spouse, $spouseRole);
            $this->assertPairDoesNotExist($member, $spouse, $ignore);
        }

        $wife = $memberRole === MarriageRole::WIFE ? $member : $spouse;
        if ($wife !== null) {
            $this->assertWifeHasNoOtherHusband($wife, $ignore, true);
        }
    }

    public function assertDistinctParticipants(User|int $member, User|int $spouse): void
    {
        if ($this->participantId($member) === $this->participantId($spouse)) {
            throw new DomainException('Member dan spouse tidak boleh merupakan user yang sama.');
        }
    }

    public function assertPairDoesNotExist(
        User|int $member,
        User|int $spouse,
        Marriage|int|null $ignore = null
    ): void {
        $memberId = $this->participantId($member);
        $spouseId = $this->participantId($spouse);
        $this->assertDistinctParticipants($memberId, $spouseId);

        $query = Marriage::query()->where(function (Builder $pairs) use ($memberId, $spouseId): void {
            $pairs->where(function (Builder $direct) use ($memberId, $spouseId): void {
                $direct->where('member_id', $memberId)
                    ->where('spouse_id', $spouseId);
            })->orWhere(function (Builder $inverse) use ($memberId, $spouseId): void {
                $inverse->where('member_id', $spouseId)
                    ->where('spouse_id', $memberId);
            });
        });
        $this->ignoreMarriage($query, $ignore);

        if ($query->lockForUpdate()->exists()) {
            throw new DomainException('Pasangan yang sama sudah mempunyai marriage.');
        }
    }

    public function assertAssignment(
        User $member,
        ?User $spouse,
        MarriageRole $memberRole,
        MarriageRole $spouseRole,
        Marriage|int|null $ignore = null
    ): void {
        $this->assertComplementaryRoles($memberRole, $spouseRole);
        $this->assertGenderMatchesRole($member, $memberRole);
        $this->assertParticipantHasNoUnclassifiedMarriage($member, $ignore);

        if ($spouse !== null) {
            $this->assertGenderMatchesRole($spouse, $spouseRole);
            $this->assertParticipantHasNoUnclassifiedMarriage($spouse, $ignore);
            $this->assertPairDoesNotExist($member, $spouse, $ignore);
        }

        $wife = $memberRole === MarriageRole::WIFE ? $member : $spouse;
        if ($wife !== null) {
            $this->assertWifeHasNoOtherHusband($wife, $ignore);
        }
    }

    /**
     * @return array{family_head_user_id: ?int, family_head_role: MarriageRole, family_head_position: string, family_head: ?User}
     */
    public function familyHeadProjection(Marriage $marriage): array
    {
        $this->assertMarriageClassified($marriage);
        $familyHeadId = $marriage->participantIdForRole(MarriageRole::HUSBAND);
        $familyHead = $marriage->participantForRole(MarriageRole::HUSBAND);
        $position = $marriage->participantPositionForRole(MarriageRole::HUSBAND);

        if ($position === null) {
            throw new DomainException("Marriage {$marriage->getKey()} tidak mempunyai husband role.");
        }

        return [
            'family_head_user_id' => $familyHeadId,
            'family_head_role' => MarriageRole::HUSBAND,
            'family_head_position' => $position,
            'family_head' => $familyHead instanceof User ? $familyHead : null,
        ];
    }

    private function participantId(User|int $participant): int
    {
        $participantId = $participant instanceof User
            ? (int) $participant->getKey()
            : $participant;

        if ($participantId < 1) {
            throw new DomainException('Participant marriage wajib mempunyai user ID yang valid.');
        }

        return $participantId;
    }

    private function ignoreMarriage(Builder $query, Marriage|int|null $ignore): void
    {
        if ($ignore === null) {
            return;
        }

        $marriageId = $ignore instanceof Marriage
            ? (int) $ignore->getKey()
            : $ignore;
        if ($marriageId < 1) {
            throw new DomainException('Marriage yang dikecualikan wajib mempunyai ID yang valid.');
        }

        $query->where('marriage_id', '!=', $marriageId);
    }
}
