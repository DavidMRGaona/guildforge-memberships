<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Privacy;

use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Domain\Privacy\Exceptions\RetentionPolicyUnavailableException;
use App\Domain\Privacy\ValueObjects\RetentionPeriod;
use DateTimeImmutable;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Services\CalendarDate;

/**
 * How long the record of whoever left is kept (memberships#122): the period of former members of the
 * site's «Privacidad» page, in whole days of the display zone. The policy is read on every call.
 *
 * Two answers that are never the same (memberships#145): `null` is a period the association switched
 * off, so records are kept without an end; when the policy cannot be read the exception goes up, so
 * nothing is erased and no default is ever assumed.
 */
final readonly class FormerMemberRetention
{
    public function __construct(
        private RetentionPolicyInterface $policy,
    ) {}

    /**
     * The period in force; null while it is switched off.
     *
     * @throws RetentionPolicyUnavailableException
     */
    public function period(): ?RetentionPeriod
    {
        return $this->policy->period(RetentionPeriodKey::FormerMembers);
    }

    /**
     * The day the record of somebody who left on that day is anonymized; null when it never is.
     *
     * @throws RetentionPolicyUnavailableException
     */
    public function endsOn(DateTimeImmutable $leftOn): ?DateTimeImmutable
    {
        return $this->period()?->after($leftOn);
    }

    /**
     * The night this record is anonymized, the only answer to that question: what the panel and the person
     * are told, and what the nightly run goes by. Null when it never is. The period counts from the day they
     * left, and a membership that has not ended only puts it off until the day after it does. For somebody
     * who is still a member, the day it would be if they left today: it is only told, since nobody's record
     * is emptied while it is not blocked (isOverForRecord() and whoever erases check that apart).
     *
     * @throws RetentionPolicyUnavailableException
     */
    public function endsForRecord(MemberModel $member): ?DateTimeImmutable
    {
        $day = $this->endsOn($member->retentionCountsFrom() ?? CalendarDate::today());

        return $day instanceof DateTimeImmutable
            ? max($day, $member->unfinishedMembershipEndsOn()?->modify('+1 day'))
            : null;
    }

    /** @throws RetentionPolicyUnavailableException */
    public function isOverForRecord(MemberModel $member): bool
    {
        return $member->isBlocked() && $this->hasCome($this->endsForRecord($member));
    }

    /**
     * For what warns before saving that day: whether the next nightly run may empty the record, which is not
     * undone. It runs at midnight of the display zone (MembershipsServiceProvider), so a period that ends
     * tomorrow is over by then. One nobody can read may be over too, and one that is off never is.
     */
    public function mayEndByNextRun(DateTimeImmutable $leftOn): bool
    {
        try {
            $day = $this->endsOn($leftOn);
        } catch (RetentionPolicyUnavailableException) {
            return true;
        }

        return $day instanceof DateTimeImmutable && $day <= CalendarDate::today()->modify('+1 day');
    }

    /**
     * Whoever left after this day is still inside the period; null when everybody is. A day of slack,
     * since the 29th of February counts back and forth differently: isOverForRecord() decides.
     *
     * @throws RetentionPolicyUnavailableException
     */
    public function lastDayToCheck(): ?DateTimeImmutable
    {
        return $this->period()?->before(CalendarDate::today())->modify('+1 day');
    }

    /** Whether that day is today or has gone by: the next nightly run empties the record */
    public function hasCome(?DateTimeImmutable $day): bool
    {
        return $day instanceof DateTimeImmutable && $day <= CalendarDate::today();
    }
}
