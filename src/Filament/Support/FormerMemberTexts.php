<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Support;

use App\Domain\Privacy\Exceptions\RetentionPolicyUnavailableException;
use App\Domain\Privacy\ValueObjects\RetentionPeriod;
use DateTimeImmutable;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberRetention;

/**
 * What the panel says of how long the records of former members are kept (memberships#145), with the
 * period the site has when it is shown: on, switched off (no end date) or impossible to read (then it
 * gives no figure, and never says that they are kept for ever).
 */
final readonly class FormerMemberTexts
{
    private const string TEXTS = 'memberships::memberships.';

    public function __construct(
        private FormerMemberRetention $retention,
    ) {}

    /** How long they are kept and what happens then */
    public function howLong(): string
    {
        try {
            $period = $this->retention->period();
        } catch (RetentionPolicyUnavailableException) {
            return __(self::TEXTS.'former_members.unreadable');
        }

        return $period instanceof RetentionPeriod
            ? __(self::TEXTS.'former_members.period', ['period' => trans_choice(self::TEXTS.'former_members.units.'.$period->unit->value, $period->amount, ['count' => $period->amount])])
            : __(self::TEXTS.'former_members.no_end');
    }

    /** When a blocked record loses its data; null for one that is not blocked or has none left */
    public function whenEmptied(MemberModel $member): ?string
    {
        if (! $member->isBlocked() || $member->anonymized_at !== null) {
            return null;
        }

        try {
            $day = $this->retention->endsForRecord($member);
        } catch (RetentionPolicyUnavailableException) {
            return __(self::TEXTS.'former_members.record.unreadable');
        }

        return match (true) {
            ! $day instanceof DateTimeImmutable => __(self::TEXTS.'former_members.record.no_end'),
            $this->retention->hasCome($day) => __(self::TEXTS.'former_members.record.over'),
            default => __(self::TEXTS.'former_members.record.day', ['day' => $day->format('d/m/Y')]),
        };
    }

    /** What the dialogs say of marking somebody as left (`description`) or deleting them (`delete_description`) */
    public function leaving(string $dialog): string
    {
        try {
            $when = $this->retention->period() instanceof RetentionPeriod ? '' : '_no_end';
        } catch (RetentionPolicyUnavailableException) {
            $when = '_unreadable';
        }

        return __(self::TEXTS.'leaving.'.$dialog.$when);
    }

    /** The box for somebody who left so long ago that the next nightly run empties the record, or may do it */
    public function retentionOver(): string
    {
        try {
            $this->retention->period();
        } catch (RetentionPolicyUnavailableException) {
            return __(self::TEXTS.'fields.retention_over_unreadable');
        }

        return __(self::TEXTS.'fields.retention_over');
    }
}
