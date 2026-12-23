<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Privacy;

use Illuminate\Database\Eloquent\Builder;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use SensitiveParameter;

/**
 * Remembers that several records had an address once only one is left with it (memberships#139).
 * Otherwise that one would be handed over to whoever has the address, as if it were theirs.
 *
 * The name says nothing here: a father and a son may share it, and the address too.
 */
final class SharedAddresses
{
    /** An address as it is compared; empty when there is none */
    public static function key(#[SensitiveParameter] ?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }

    /** A record is about to stop having an address: deleted, anonymized or with another one. The rest are marked. */
    public static function leave(string $memberId, #[SensitiveParameter] ?string $email): void
    {
        $address = self::key($email);

        if ($address === '') {
            return;
        }

        $sharing = self::lock([$memberId], [$address]);
        $left = array_values(array_diff($sharing, [$memberId]));

        if ($left !== []) {
            // The column alone: a record with no day of leaving counts its period from when it was last written
            MemberModel::everyRecord()->whereKey($left)->toBase()->update(['email_is_shared' => true]);
        }
    }

    /**
     * Locks records with all those that share their address, in the order of their ids: two that leave
     * the same address at once wait for each other instead of blocking each other. For whoever locks its
     * own record first and then writes it.
     *
     * @param  array<int, string>  $memberIds
     */
    public static function lockTogether(array $memberIds): void
    {
        $addresses = MemberModel::everyRecord()->whereKey($memberIds)->pluck('email')
            ->map(static fn (?string $email): string => self::key($email))
            ->filter(static fn (string $address): bool => $address !== '')
            ->unique()
            ->values();

        self::lock($memberIds, $addresses->all());
    }

    /**
     * @param  array<int, string>  $memberIds
     * @param  array<int, string>  $addresses
     * @return list<string> the ids of the records locked, but for those already anonymized
     */
    private static function lock(array $memberIds, #[SensitiveParameter] array $addresses): array
    {
        return array_values(MemberModel::everyRecord()
            ->whereNull('anonymized_at')
            ->where(static function (Builder $query) use ($memberIds, $addresses): void {
                $query->whereKey($memberIds);

                foreach ($addresses as $address) {
                    $query->orWhereRaw('LOWER(TRIM(email)) = ?', [$address]);
                }
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id'])
            ->map(static fn (MemberModel $member): string => $member->id)
            ->all());
    }
}
