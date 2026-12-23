<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Privacy;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Builder;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use SensitiveParameter;

/**
 * Remembers that several records had an address once only one is left with it (memberships#139).
 * Otherwise that one would be handed over to whoever has the address, as if it were theirs.
 *
 * The name says nothing here: a father and a son may share it, and the address too.
 *
 * A record that loses its account is marked too when its address was not the account's.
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
            self::mark($left);
        }
    }

    /**
     * Whether a record that loses its account would be found by an address that account never proved its
     * own: a child's with the address of a parent, who would be taken for the child.
     *
     * @param  string|null  $verified  the address the account verified, if any
     */
    public static function isOfSomebodyElse(#[SensitiveParameter] ?string $email, #[SensitiveParameter] ?string $verified): bool
    {
        $address = self::key($email);

        return $address !== '' && $address !== self::key($verified);
    }

    /** The address of an account that counts as its own, a deactivated one included */
    public static function verifiedBy(?UserModel $account): ?string
    {
        return $account?->email_verified_at === null ? null : $account->email;
    }

    /** Whether the record of an account has an address that account, deactivated or not, never proved its own */
    public static function neverProvedBy(string $accountId, #[SensitiveParameter] ?string $email): bool
    {
        return self::isOfSomebodyElse($email, self::verifiedBy(UserModel::withTrashed()->whereKey($accountId)->first()));
    }

    /** An account is about to be deleted for good: the database takes the link off its records, with no model event */
    public static function accountGoes(UserModel $account): void
    {
        $verified = self::verifiedBy($account);
        $unproven = MemberModel::everyRecord()->where('user_id', $account->id)->get(['id', 'email'])
            ->filter(static fn (MemberModel $member): bool => self::isOfSomebodyElse($member->email, $verified));

        if ($unproven->isNotEmpty()) {
            self::mark($unproven->modelKeys());
        }
    }

    /**
     * Writes the column alone, whatever a model read before says: a record with no day of leaving counts
     * its period from when it was last written. An anonymized one has no address to say it of.
     *
     * @param  array<int, int|string>  $memberIds
     * @return int how many were written
     */
    public static function mark(array $memberIds, bool $shared = true): int
    {
        return MemberModel::everyRecord()
            ->whereKey($memberIds)
            ->whereNull('anonymized_at')
            ->toBase()
            ->update(['email_is_shared' => $shared]);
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
