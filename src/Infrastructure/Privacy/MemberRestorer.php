<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Privacy;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\DB;
use Modules\Memberships\Domain\Enums\MemberRestorationOutcome;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Throwable;

/**
 * Brings deleted records back (memberships#161). Each one is decided on its locked row, read again, with the
 * same locks and in the same order as whoever empties it (FormerMemberAnonymizer, FormerMemberRecordEmptier):
 * the copy the panel had read would bring back a record that names nobody, without the day they left.
 *
 * Through the model, so that MemberModelObserver gives the role and the activity back.
 */
final readonly class MemberRestorer
{
    public function __construct(
        private ImpersonationContextInterface $impersonation,
        private Gate $gate,
    ) {}

    public function restore(string $memberId, UserModel $actor): MemberRestorationOutcome
    {
        if ($this->impersonation->mode() === ImpersonationMode::ReadOnly) {
            return MemberRestorationOutcome::Impersonating;
        }

        return DB::transaction(function () use ($memberId, $actor): MemberRestorationOutcome {
            SharedAddresses::lockTogether([$memberId]);
            $member = MemberModel::everyRecord()->whereKey($memberId)->lockForUpdate()->first();
            $refusal = $this->refusal($member, $actor);

            if (! $member instanceof MemberModel || $refusal instanceof MemberRestorationOutcome) {
                return $refusal ?? MemberRestorationOutcome::Gone;
            }

            $member->restore();

            return MemberRestorationOutcome::Restored;
        });
    }

    /**
     * Each one on its own: one that stays or fails never stops the others.
     *
     * @param  array<int, string>  $memberIds
     * @return array<string, MemberRestorationOutcome|null> by id, in the order of the ids; null when it failed
     */
    public function restoreAll(array $memberIds, UserModel $actor): array
    {
        sort($memberIds);

        // Inside a transaction what each one locks stays locked until the end: all at once then, so two that
        // restore the same ones never wait for each other
        if (DB::transactionLevel() > 0) {
            SharedAddresses::lockTogether($memberIds);
        }

        $outcomes = [];
        $reported = false;

        foreach ($memberIds as $memberId) {
            try {
                $outcomes[$memberId] = $this->restore($memberId, $actor);
            } catch (Throwable $exception) {
                $outcomes[$memberId] = null;

                // The rest would most likely say the same
                if (! $reported) {
                    report($exception);
                    $reported = true;
                }
            }
        }

        return $outcomes;
    }

    /** Why this record cannot be restored as it is now, null when it can: only to tell somebody, restore() decides again */
    public function whyNot(string $memberId, UserModel $actor): ?MemberRestorationOutcome
    {
        return $this->refusal(MemberModel::everyRecord()->whereKey($memberId)->first(), $actor);
    }

    /**
     * The same for many, read at once
     *
     * @param  list<string>  $memberIds
     * @return array<string, MemberRestorationOutcome|null> by id
     */
    public function whyNotEach(array $memberIds, UserModel $actor): array
    {
        $members = MemberModel::everyRecord()->whereKey($memberIds)->get()->keyBy('id');
        $reasons = [];

        foreach ($memberIds as $memberId) {
            $reasons[$memberId] = $this->refusal($members->get($memberId), $actor);
        }

        return $reasons;
    }

    private function refusal(?MemberModel $member, UserModel $actor): ?MemberRestorationOutcome
    {
        $gate = $this->gate->forUser($actor);

        return match (true) {
            // Nothing of a record is told to whoever could not have restored it
            $member instanceof MemberModel ? $gate->denies('delete', $member) : $gate->denies('viewBlocked', MemberModel::class) => MemberRestorationOutcome::NotAllowed,
            ! $member instanceof MemberModel => MemberRestorationOutcome::Gone,
            $member->anonymized_at !== null => MemberRestorationOutcome::Anonymized,
            ! $member->trashed() => MemberRestorationOutcome::NotDeleted,
            $gate->denies('restore', $member) => MemberRestorationOutcome::NotAllowed,
            default => null,
        };
    }
}
