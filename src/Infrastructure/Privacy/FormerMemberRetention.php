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

    /** @throws RetentionPolicyUnavailableException */
    public function isOver(DateTimeImmutable $leftOn): bool
    {
        return self::hasCome($this->endsOn($leftOn));
    }

    /**
     * The day this record is anonymized, or would be if they left today; null when it never is. While a
     * membership has not ended it is not even beginning, whatever day the record says they left.
     *
     * @throws RetentionPolicyUnavailableException
     */
    public function endsForRecord(MemberModel $member): ?DateTimeImmutable
    {
        $leftOn = $member->hasUnfinishedMembership() ? null : $member->leftOn();

        return $this->endsOn($leftOn ?? CalendarDate::today());
    }

    /** @throws RetentionPolicyUnavailableException */
    public function isOverForRecord(MemberModel $member): bool
    {
        return $member->isBlocked() && self::hasCome($this->endsForRecord($member));
    }

    /** For what warns of it: a period nobody can read may be over too, one that is off never is */
    public function isOverOrUnknown(DateTimeImmutable $leftOn): bool
    {
        try {
            return $this->isOver($leftOn);
        } catch (RetentionPolicyUnavailableException) {
            return true;
        }
    }

    /**
     * Whoever left after this day is still inside the period; null when everybody is. A day of slack,
     * since the 29th of February counts back and forth differently: isOver() decides.
     *
     * @throws RetentionPolicyUnavailableException
     */
    public function lastDayToCheck(): ?DateTimeImmutable
    {
        return $this->period()?->before(CalendarDate::today())->modify('+1 day');
    }

    private static function hasCome(?DateTimeImmutable $day): bool
    {
        return $day instanceof DateTimeImmutable && $day <= CalendarDate::today();
    }
}
