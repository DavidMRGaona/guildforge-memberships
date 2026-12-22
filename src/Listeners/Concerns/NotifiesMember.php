<?php

declare(strict_types=1);

namespace Modules\Memberships\Listeners\Concerns;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Modules\Memberships\Domain\Entities\Member;
use Modules\Memberships\Notifications\MembershipExpiredNotification;
use Modules\Memberships\Notifications\MembershipExpiringNotification;
use Modules\Memberships\Notifications\PaymentOverdueNotification;

trait NotifiesMember
{
    /**
     * Send to the linked account when there is one, otherwise to the member's own email. Queued once
     * the change it tells about is saved, never for one that is undone (memberships#123).
     */
    private function notifyMember(Member $member, MembershipExpiredNotification|MembershipExpiringNotification|PaymentOverdueNotification $notification): void
    {
        $notification->afterCommit();

        if ($member->isLinkedToUser()) {
            $user = UserModel::find($member->userId);

            if ($user !== null) {
                $user->notify($notification);

                return;
            }
        }

        if ($member->email !== null && $member->email !== '') {
            NotificationFacade::route('mail', $member->email)->notify($notification);
        }
    }
}
