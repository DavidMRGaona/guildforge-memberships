<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Privacy;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Memberships\Domain\Enums\LeavingDayCorrectionOutcome;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Services\CalendarDate;
use Modules\Memberships\Infrastructure\Services\LeavingDayRule;

/**
 * Gives the record of somebody who left the real day they did, without bringing them back (memberships#154):
 * their status never changes, so neither does the role of their account. Everything is decided on the locked
 * row, read again: the nightly run may have emptied it, or somebody reactivated, deleted or corrected it.
 *
 * It locks that row alone, unlike whoever empties or restores one (SharedAddresses::lockTogether()): the
 * address stays, so no other record is written, and waiting for a single row never blocks two each other.
 */
final readonly class LeavingDayCorrector
{
    public function __construct(
        private FormerMemberRetention $retention,
        private ImpersonationContextInterface $impersonation,
        private Gate $gate,
    ) {}

    /**
     * @param  bool  $retentionAccepted  whether somebody accepted that the next nightly run may empty the record
     * @param  DateTimeImmutable|null  $real  the real day when the record was read, null for an estimated one
     */
    public function correct(string $memberId, DateTimeImmutable $day, bool $retentionAccepted, ?DateTimeImmutable $real, UserModel $actor): LeavingDayCorrectionOutcome
    {
        if ($this->impersonation->mode() === ImpersonationMode::ReadOnly) {
            return LeavingDayCorrectionOutcome::Impersonating;
        }

        return DB::transaction(function () use ($memberId, $day, $retentionAccepted, $real, $actor): LeavingDayCorrectionOutcome {
            $member = MemberModel::everyRecord()->whereKey($memberId)->lockForUpdate()->first();
            $refusal = $this->refusal($member, $actor);

            if (! $member instanceof MemberModel || $refusal instanceof LeavingDayCorrectionOutcome) {
                return $refusal ?? LeavingDayCorrectionOutcome::Gone;
            }

            $refusal = $this->refusalOfDay($member, $day->format('Y-m-d'), $retentionAccepted, $real?->format('Y-m-d'));

            if ($refusal instanceof LeavingDayCorrectionOutcome) {
                return $refusal;
            }

            $member->correctLeavingDay($day);
            DB::afterCommit(static fn () => Log::info('Memberships: the day a former member left corrected from the panel', ['actor_id' => $actor->id, 'member_id' => $memberId]));

            return LeavingDayCorrectionOutcome::Corrected;
        });
    }

    /** Why this record has no day to correct as it is now, null when it has: only to tell somebody, correct() decides again */
    public function whyNot(string $memberId, UserModel $actor): ?LeavingDayCorrectionOutcome
    {
        return $this->refusal(MemberModel::everyRecord()->whereKey($memberId)->first(), $actor);
    }

    private function refusal(?MemberModel $member, UserModel $actor): ?LeavingDayCorrectionOutcome
    {
        $gate = $this->gate->forUser($actor);

        return match (true) {
            // Nothing of a record is told to whoever may not see it, not even that it is gone
            $gate->denies('viewBlocked', MemberModel::class),
            $member instanceof MemberModel && $gate->denies('update', $member) => LeavingDayCorrectionOutcome::NotAllowed,
            ! $member instanceof MemberModel => LeavingDayCorrectionOutcome::Gone,
            $member->anonymized_at !== null => LeavingDayCorrectionOutcome::Anonymized,
            $member->trashed() => LeavingDayCorrectionOutcome::Deleted,
            ! $member->isBlocked() => LeavingDayCorrectionOutcome::StillMember,
            $gate->denies('correctLeavingDay', $member) => LeavingDayCorrectionOutcome::NotAllowed,
            default => null,
        };
    }

    private function refusalOfDay(MemberModel $member, string $day, bool $retentionAccepted, ?string $real): ?LeavingDayCorrectionOutcome
    {
        return match (true) {
            $member->realLeavingDay()?->format('Y-m-d') !== $real => LeavingDayCorrectionOutcome::Changed,
            LeavingDayRule::isToCome($day) => LeavingDayCorrectionOutcome::ToCome,
            LeavingDayRule::isBeforeJoining($day, CalendarDate::of($member->joined_at)->format('Y-m-d')) => LeavingDayCorrectionOutcome::BeforeJoining,
            ! $retentionAccepted && $this->retention->mayEndByNextRun(CalendarDate::parse($day)) => LeavingDayCorrectionOutcome::RetentionOver,
            default => null,
        };
    }
}
