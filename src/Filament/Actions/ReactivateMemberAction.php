<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Actions;

use Filament\Actions\Action;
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
            ->action(function (MemberModel $record, Action $action, Component $livewire): void {
                $record->update(['status' => MemberStatus::Active]);
                $action->success();

                // The form was filled while it could only be read
                if ($livewire instanceof EditMember) {
                    $livewire->redirect(MemberResource::getUrl('edit', ['record' => $record]));
                }
            });
    }
}
