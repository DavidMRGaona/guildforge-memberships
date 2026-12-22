<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Privacy;

use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\Privacy\Exceptions\RetentionPolicyUnavailableException;
use DateTimeImmutable;
use Modules\Memberships\Infrastructure\Services\CalendarDate;

/**
 * How long the record of whoever left is kept (memberships#122): the period of former members of the
 * site's «Privacidad» page, in whole days of the display zone. The policy is read on every call, and
 * when it cannot be read the exception goes up: nothing is erased, no default is ever assumed.
 */
final readonly class FormerMemberRetention
{
    public function __construct(
        private RetentionPolicyInterface $policy,
    ) {}

    /**
     * The day the record of somebody who left on that day is anonymized.
     *
     * @throws RetentionPolicyUnavailableException
     */
    public function endsOn(DateTimeImmutable $leftOn): DateTimeImmutable
    {
        return $this->policy->formerMembers()->after($leftOn);
    }

    /** @throws RetentionPolicyUnavailableException */
    public function isOver(DateTimeImmutable $leftOn): bool
    {
        return $this->endsOn($leftOn) <= CalendarDate::today();
    }

    /** For what warns of it: a period nobody can read may be over too */
    public function isOverOrUnknown(DateTimeImmutable $leftOn): bool
    {
        try {
            return $this->isOver($leftOn);
        } catch (RetentionPolicyUnavailableException) {
            return true;
        }
    }

    /**
     * Whoever left after this day is still inside the period. A day of slack, since the 29th of
     * February counts back and forth differently: isOver() decides.
     *
     * @throws RetentionPolicyUnavailableException
     */
    public function lastDayToCheck(): DateTimeImmutable
    {
        return $this->policy->formerMembers()->before(CalendarDate::today())->modify('+1 day');
    }
}
