<?php

declare(strict_types=1);

namespace Modules\Memberships\Policies;

use App\Infrastructure\Authorization\Policies\AuthorizesWithPermissions;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;

final class MemberPolicy
{
    use AuthorizesWithPermissions;

    /** Besides what each thing needs, to see or touch the record of whoever left (art. 32 LOPDGDD) */
    public const string VIEW_BLOCKED = 'memberships:members.view_blocked';

    /** To take the name and contact away from one of those records before its time (memberships#145) */
    public const string ANONYMIZE = 'memberships:members.anonymize';

    /** The blocked records at all: the list's filter */
    public function viewBlocked(UserModel $user): bool
    {
        return $this->authorizeAll($user, ['memberships:members.view_any', self::VIEW_BLOCKED]);
    }

    public function viewAny(UserModel $user): bool
    {
        return $this->authorize($user, 'memberships:members.view_any');
    }

    public function view(UserModel $user, MemberModel $member): bool
    {
        return $this->authorizeOn($user, $member, 'memberships:members.view');
    }

    public function create(UserModel $user): bool
    {
        return $this->authorize($user, 'memberships:members.create');
    }

    public function update(UserModel $user, MemberModel $member): bool
    {
        return $this->authorizeOn($user, $member, 'memberships:members.update');
    }

    public function delete(UserModel $user, MemberModel $member): bool
    {
        return $this->authorizeOn($user, $member, 'memberships:members.delete');
    }

    public function restore(UserModel $user, MemberModel $member): bool
    {
        return $member->anonymized_at === null && $this->authorizeOn($user, $member, 'memberships:members.delete');
    }

    public function forceDelete(UserModel $user, MemberModel $member): bool
    {
        return $this->authorizeOn($user, $member, 'memberships:members.delete');
    }

    /** Back to the association: the record is unblocked with its history. One that is anonymized is nobody's any more */
    public function reactivate(UserModel $user, MemberModel $member): bool
    {
        return $member->isBlocked()
            && ! $member->trashed()
            && $member->anonymized_at === null
            && $this->update($user, $member);
    }

    /**
     * The real day they left (memberships#154), by whoever may bring them back: reactivating them and saying
     * again that they left already gave another day, so it needs no more than that.
     */
    public function correctLeavingDay(UserModel $user, MemberModel $member): bool
    {
        return $this->reactivate($user, $member);
    }

    /** The permissions to empty records of former members, whichever they are */
    public function emptyRecords(UserModel $user): bool
    {
        return $this->viewBlocked($user) && $this->authorize($user, self::ANONYMIZE);
    }

    /** Empties a record that still has something, never a member's; whether a membership stops it is said when asked */
    public function emptyRecord(UserModel $user, MemberModel $member): bool
    {
        return $member->isBlocked()
            && $member->anonymized_at === null
            && $this->emptyRecords($user);
    }

    /** Whether several people use the address of a blocked record, whose form can only be read (memberships#139) */
    public function markSharedAddress(UserModel $user, MemberModel $member): bool
    {
        return $member->isBlocked()
            && $member->anonymized_at === null
            && trim((string) $member->email) !== ''
            && $this->update($user, $member);
    }

    private function authorizeOn(UserModel $user, MemberModel $member, string $permission): bool
    {
        return $this->authorize($user, $permission)
            && (! $member->isBlocked() || $this->authorize($user, self::VIEW_BLOCKED));
    }
}
