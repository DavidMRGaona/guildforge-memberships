<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Privacy;

use Illuminate\Support\Facades\DB;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;

/**
 * Takes away what names somebody from the record they left (memberships#122): «Socio/a nº X», with no
 * contact, birth date, address, account or notes. Its memberships and payments stay, for the accounts,
 * the activity report and transparency, without their notes and references, which people write freely.
 *
 * Quietly, in the caller's transaction: nothing changes for the role, the activity or the payments,
 * which the record already did not give or still do, and it also runs for a preview that is undone.
 */
final readonly class FormerMemberAnonymizer
{
    /** The record comes locked, and its period over: deciding that is for the caller */
    public function anonymize(MemberModel $member): void
    {
        // Quietly, so the model does not say it
        SharedAddresses::leave($member->id, $member->getOriginal('email'));
        // Another one anonymized just before may have marked it, once it was read
        SharedAddresses::mark([$member->id], false);

        $periods = MembershipModel::query()->withBlocked()->where('member_id', $member->id);

        MembershipFeeModel::query()
            ->withBlocked()
            ->whereIn('membership_id', (clone $periods)->select('id'))
            ->where(static fn ($fee) => $fee->whereNotNull('notes')->orWhereNotNull('transaction_reference'))
            ->update(['notes' => null, 'transaction_reference' => null]);
        $periods->whereNotNull('notes')->update(['notes' => null]);

        $member->forceFill([
            'left_on' => $member->leftOn()?->format('Y-m-d'),
            'first_name' => __('memberships::memberships.anonymous.first_name'),
            'last_name' => __('memberships::memberships.anonymous.last_name', ['number' => $member->member_number]),
            'email' => null,
            'email_is_shared' => false,
            'phone' => null,
            'birth_date' => null,
            'address' => null,
            'notes' => null,
            'user_id' => null,
            'anonymized_at' => now(),
        ])->saveQuietly();
    }

    /**
     * One record of the nightly run, read again with its row locked: somebody may have come back.
     */
    public function anonymizeIfOver(string $memberId, FormerMemberRetention $retention): bool
    {
        return DB::transaction(function () use ($memberId, $retention): bool {
            SharedAddresses::lockTogether([$memberId]);
            $member = MemberModel::everyRecord()->whereKey($memberId)->lockForUpdate()->first();

            if (! $member instanceof MemberModel || $member->anonymized_at !== null || ! $retention->isOverForRecord($member)) {
                return false;
            }

            $this->anonymize($member);

            return true;
        });
    }
}
