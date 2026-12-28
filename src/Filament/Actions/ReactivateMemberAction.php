<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Actions;

use Filament\Actions\Action;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;

/**
 * Whoever left comes back (memberships#122): their record is unblocked as it was, with its number,
 * memberships and payments. A deleted one is restored instead, and an anonymized one names nobody.
 */
final class ReactivateMemberAction
{
    public const string NAME = 'reactivate';

    public static function make(): Action
    {
        return Action::make(self::NAME)
            ->label(__('memberships::memberships.actions.reactivate'))
            ->icon('heroicon-m-arrow-uturn-left')
            ->color('gray')
            ->authorize(self::NAME)
            ->requiresConfirmation()
            ->modalDescription(__('memberships::memberships.actions.reactivate_description'))
            ->successNotificationTitle(__('memberships::memberships.actions.reactivated'))
            ->failureNotificationTitle(__('memberships::memberships.actions.not_reactivated'))
            ->failureNotificationBody(__('memberships::memberships.actions.not_reactivated_description'))
            ->action(function (MemberModel $record, Action $action, Component $livewire): void {
                self::reactivate($record->id) ? $action->success() : $action->failure();

                // The form was filled while it could only be read
                if ($livewire instanceof EditMember) {
                    $livewire->redirect(MemberResource::getUrl('edit', ['record' => $record]));
                }
            });
    }

    /**
     * On the locked row, read again: the copy the page had read would bring back a record emptied meanwhile,
     * and would leave on it the day they left when somebody had just corrected it (memberships#154).
     */
    private static function reactivate(string $memberId): bool
    {
        return DB::transaction(static function () use ($memberId): bool {
            $member = MemberModel::everyRecord()->whereKey($memberId)->lockForUpdate()->first();

            return $member instanceof MemberModel
                && (auth()->user()?->can(self::NAME, $member) ?? false)
                && $member->update(['status' => MemberStatus::Active]);
        });
    }
}
