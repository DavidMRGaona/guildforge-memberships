<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Association;

use App\Application\Authorization\Contracts\AssociationMemberHistoryProviderInterface;
use App\Application\Authorization\DTOs\MembersByAgeDTO;
use App\Application\Authorization\DTOs\ProvidedAccountMembershipsDTO;
use App\Application\Authorization\DTOs\ProvidedMemberMovementDTO;
use App\Domain\Authorization\Enums\AssociationMembershipStatus;
use App\Domain\Authorization\ValueObjects\AgeBands;
use App\Domain\Authorization\ValueObjects\MembershipDay;
use App\Domain\Authorization\ValueObjects\MembershipPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Services\CalendarDate;
use Modules\Memberships\Infrastructure\Services\MembershipSettingsReader;

/**
 * Who was a member on a day, and the members of a period, for the core's member history (core#1022,
 * memberships#117). MemberDays says which days each record counts.
 *
 * Every record is read, blocked and deleted ones too: who left was a member all the same on the days
 * they were. Only a status for each account asked about and figures come out, never who they are nor a
 * date of birth, and neither names nor contact details are even read. Whatever cannot be read throws.
 *
 * A person is a record, however many memberships it has, as in today's count (MembersRegisterCount).
 */
final readonly class MembersRegisterHistory implements AssociationMemberHistoryProviderInterface
{
    /** What MemberDays needs of a record */
    private const array MEMBER_COLUMNS = ['id', 'user_id', 'member_type', 'status', 'joined_at', 'left_on', 'left_by', 'anonymized_at', 'deleted_at', 'updated_at'];

    private const string MEMBERSHIPS = 'memberships:id,member_id,start_date,end_date,status,expired_at';

    public function __construct(
        private MembershipSettingsReader $settings,
    ) {}

    /**
     * An account linked to several records was a member when any of them says so, and it is unknown when
     * none does and one cannot tell.
     *
     * Somebody suspended is unknown today, whatever their memberships: they still belong to the association,
     * and the core deactivates the accounts nobody uses of whoever is not a member. The figures do not see
     * it: they leave them out today, as today's count does.
     */
    public function membersOn(MembershipDay $day, array $accountIds): ProvidedAccountMembershipsDTO
    {
        $today = CalendarDate::today();
        $permanentTypes = $this->settings->permanentMemberTypes();
        $isToday = $day->value === $today->format('Y-m-d');
        $statuses = array_fill_keys($accountIds, AssociationMembershipStatus::NotMember);

        foreach ($this->records(static fn (Builder $query): Builder => $query->whereIn('user_id', $accountIds)) as $member) {
            $account = strtolower((string) $member->user_id);
            $status = $isToday && $member->status === MemberStatus::Suspended && ! $member->isBlocked()
                ? AssociationMembershipStatus::Unknown
                : MemberDays::of($member, $permanentTypes, $today)->statusOn($day);

            if ($status === AssociationMembershipStatus::Member || $statuses[$account] === AssociationMembershipStatus::NotMember) {
                $statuses[$account] = $status;
            }
        }

        return new ProvidedAccountMembershipsDTO($statuses, approximate: ! $isToday);
    }

    public function movement(MembershipPeriod $period, ?AgeBands $bands): ProvidedMemberMovementDTO
    {
        $today = CalendarDate::today();
        $permanentTypes = $this->settings->permanentMemberTypes();
        $isMovementKnown = true;
        $opening = $joined = $left = $closing = $withoutBirthDate = 0;
        $byAge = array_fill(0, count($bands->starts ?? []), 0);

        foreach ($this->records(columns: $bands instanceof AgeBands ? ['birth_date'] : []) as $member) {
            $days = MemberDays::of($member, $permanentTypes, $today);
            $atTheStart = $days->statusOn($period->dayBefore());
            $atTheClose = $days->statusOn($period->lastDay);
            // Whoever was there at the start is counted already, whatever happened later
            $everThere = $atTheStart === AssociationMembershipStatus::NotMember ? $days->statusDuring($period) : $atTheStart;

            // One person nobody can tell about, and the figure would be a guess
            if ($atTheClose === AssociationMembershipStatus::Unknown) {
                return ProvidedMemberMovementDTO::unknown();
            }

            if ($everThere === AssociationMembershipStatus::Unknown) {
                $isMovementKnown = false;
            }

            $wasThere = $everThere === AssociationMembershipStatus::Member;
            $opening += (int) ($atTheStart === AssociationMembershipStatus::Member);
            $joined += (int) ($wasThere && $atTheStart === AssociationMembershipStatus::NotMember);

            if ($atTheClose === AssociationMembershipStatus::NotMember) {
                $left += (int) $wasThere;

                continue;
            }

            $closing++;

            if ($bands instanceof AgeBands) {
                $band = $bands->indexOf($this->bornOn($member), $period->lastDay);

                if ($band === null) {
                    $withoutBirthDate++;
                } else {
                    $byAge[$band]++;
                }
            }
        }

        return new ProvidedMemberMovementDTO(
            opening: $isMovementKnown ? $opening : null,
            joined: $isMovementKnown ? $joined : null,
            left: $isMovementKnown ? $left : null,
            closing: $closing,
            closingByAge: $bands instanceof AgeBands ? new MembersByAgeDTO($bands, array_values($byAge), $withoutBirthDate) : null,
            // It always starts with the members of a past day
            approximate: true,
        );
    }

    /**
     * In two queries, however many records there are.
     *
     * @param  (callable(Builder<MemberModel>): Builder<MemberModel>)|null  $which  every one without it
     * @param  list<string>  $columns  besides the ones always read
     * @return Collection<int, MemberModel>
     */
    private function records(?callable $which = null, array $columns = []): Collection
    {
        $query = MemberModel::everyRecord()->with(self::MEMBERSHIPS);

        return ($which === null ? $query : $which($query))->get([...self::MEMBER_COLUMNS, ...$columns]);
    }

    private function bornOn(MemberModel $member): ?MembershipDay
    {
        return $member->birth_date === null ? null : MembershipDay::of($member->birth_date);
    }
}
