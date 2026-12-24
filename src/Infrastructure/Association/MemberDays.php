<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Association;

use App\Domain\Authorization\Enums\AssociationMembershipStatus;
use App\Domain\Authorization\ValueObjects\MembershipDay;
use App\Domain\Authorization\ValueObjects\MembershipPeriod;
use DateTimeImmutable;
use Modules\Memberships\Domain\Entities\Member;
use Modules\Memberships\Domain\Enums\MembershipStatus;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Infrastructure\Services\CalendarDate;

/**
 * The days one record was a member (memberships#117), as each day ended: calendar days of the display
 * zone, written `Y-m-d`, which compare as text.
 *
 * Past days come from its memberships and, for a permanent type, from the day it joined, up to the day
 * before it left. When nobody kept that day, only a membership that was over by the time the record said
 * they had left tells until when: the days of the one in course, and of a permanent type, are unknown.
 *
 * Never from its status today, which keeps no history: who is suspended still belongs to the association,
 * so they count on past days. Today follows the rule of today's count instead (MembersRegisterCount), so
 * both always say the same.
 *
 * A membership counts by its own status:
 * - active, or expired: from its first day to its last. One expired by hand before its end, until the
 *   day before.
 * - waiting: never, it was not in force yet.
 * - cancelled: never, even if it had been active. It is annulled, as in the years as a member (MemberYears).
 */
final readonly class MemberDays
{
    /**
     * @param  list<array{string, string}>  $member  first and last day of each stretch as a member
     * @param  list<array{string, string}>  $unsure  the same of what nobody can tell, but for the days above
     */
    private function __construct(
        private array $member,
        private array $unsure,
    ) {}

    /**
     * @param  MemberModel  $member  with its memberships loaded
     * @param  list<MemberType>  $permanentTypes
     */
    public static function of(MemberModel $member, array $permanentTypes, DateTimeImmutable $today): self
    {
        $last = self::dayBefore(min($today, $member->goneBy() ?? $today));
        $isKnown = $member->knowsWhenTheyLeft();
        $days = [];
        $unsure = [];

        foreach ($member->memberships as $membership) {
            $start = $membership->start_date->toDateString();
            $end = self::lastDayInForce($membership);

            if ($end === null) {
                continue;
            }

            if ($isKnown || $end <= $last) {
                $days[] = [$start, min($last, $end)];
            } else {
                $unsure[] = [$start, $last];
            }
        }

        if (in_array($member->member_type, $permanentTypes, true)) {
            $sinceJoining = [CalendarDate::of($member->joined_at)->format('Y-m-d'), $last];

            if ($isKnown) {
                $days[] = $sinceJoining;
            } else {
                $unsure[] = $sinceJoining;
            }
        }

        if (self::isMemberToday($member, $permanentTypes, $today)) {
            $days[] = [$today->format('Y-m-d'), $today->format('Y-m-d')];
        }

        return new self($days, $unsure);
    }

    public function statusOn(MembershipDay $day): AssociationMembershipStatus
    {
        return $this->statusDuring(new MembershipPeriod($day, $day));
    }

    /** Whether they were a member some day of the period */
    public function statusDuring(MembershipPeriod $period): AssociationMembershipStatus
    {
        return match (true) {
            array_any($this->member, static fn (array $days): bool => self::overlap($days, $period)) => AssociationMembershipStatus::Member,
            array_any($this->unsure, static fn (array $days): bool => self::overlap($days, $period)) => AssociationMembershipStatus::Unknown,
            default => AssociationMembershipStatus::NotMember,
        };
    }

    /**
     * @param  array{string, string}  $days  none when they end before they start
     */
    private static function overlap(array $days, MembershipPeriod $period): bool
    {
        return max($days[0], $period->firstDay->value) <= min($days[1], $period->lastDay->value);
    }

    private static function lastDayInForce(MembershipModel $membership): ?string
    {
        $end = $membership->end_date->toDateString();

        return match ($membership->status) {
            MembershipStatus::Active => $end,
            // The daily command expires it once it is over, so this only cuts the ones expired by hand
            MembershipStatus::Expired => $membership->expired_at === null ? $end : min($end, self::dayBefore(CalendarDate::of($membership->expired_at))),
            MembershipStatus::Pending, MembershipStatus::Cancelled => null,
        };
    }

    /**
     * @param  list<MemberType>  $permanentTypes
     */
    private static function isMemberToday(MemberModel $member, array $permanentTypes, DateTimeImmutable $today): bool
    {
        return ! $member->isBlocked() && Member::qualifiesForAssociationRole(
            $member->status,
            $member->member_type,
            $member->memberships->contains(static fn (MembershipModel $membership): bool => $membership->isInForceOn($today)),
            $permanentTypes,
        );
    }

    private static function dayBefore(DateTimeImmutable $day): string
    {
        return $day->modify('-1 day')->format('Y-m-d');
    }
}
