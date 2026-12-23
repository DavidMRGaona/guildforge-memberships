<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Privacy;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Memberships\Domain\Enums\RecordEmptyingOutcome;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;

/**
 * Empties one record of a former member before its time, because the person asked for it
 * (memberships#145): what the nightly run does, whatever the retention period says, off or unreadable
 * included. Who may ask is for the caller (MemberPolicy::emptyRecord()); what may be emptied is decided
 * here, on the locked row, since somebody may have come back while the dialog was open.
 */
final readonly class FormerMemberRecordEmptier
{
    public function __construct(
        private FormerMemberAnonymizer $anonymizer,
        private ImpersonationContextInterface $impersonation,
    ) {}

    public function empty(string $memberId, string $actorId): RecordEmptyingOutcome
    {
        if ($this->impersonation->isActive()) {
            return RecordEmptyingOutcome::Impersonating;
        }

        return DB::transaction(function () use ($memberId, $actorId): RecordEmptyingOutcome {
            SharedAddresses::lockTogether([$memberId]);
            $member = MemberModel::everyRecord()->whereKey($memberId)->lockForUpdate()->first();

            $refusal = $this->refusal($member);

            if (! $member instanceof MemberModel || $refusal instanceof RecordEmptyingOutcome) {
                return $refusal ?? RecordEmptyingOutcome::Gone;
            }

            $this->anonymizer->anonymize($member);
            DB::afterCommit(static fn () => Log::info('Memberships: a former member record emptied from the panel', ['actor_id' => $actorId, 'member_id' => $memberId]));

            return RecordEmptyingOutcome::Emptied;
        });
    }

    /** Why this record cannot be emptied as it is now, null when it can: only to tell somebody, empty() decides again */
    public function whyNot(string $memberId): ?RecordEmptyingOutcome
    {
        return $this->refusal(MemberModel::everyRecord()->whereKey($memberId)->first());
    }

    private function refusal(?MemberModel $member): ?RecordEmptyingOutcome
    {
        return match (true) {
            ! $member instanceof MemberModel => RecordEmptyingOutcome::Gone,
            $member->anonymized_at !== null => RecordEmptyingOutcome::AlreadyEmpty,
            ! $member->isBlocked() => RecordEmptyingOutcome::StillMember,
            $member->hasUnfinishedMembership() => RecordEmptyingOutcome::UnfinishedMembership,
            default => null,
        };
    }
}
