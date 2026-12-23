<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Actions;

use Filament\Actions\Action;
use Livewire\Component;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\SharedAddresses;

/**
 * Says whether several people use the address of a blocked record (memberships#139), whose form can only
 * be read: a child who left may have the address of a parent. The others have a box in their form.
 */
final class SharedAddressActions
{
    public const string MARK = 'markSharedAddress';

    public const string UNMARK = 'unmarkSharedAddress';

    /**
     * Only the one that would change something shows.
     *
     * @return array{Action, Action}
     */
    public static function make(): array
    {
        return [self::action(self::MARK, true), self::action(self::UNMARK, false)];
    }

    private static function action(string $name, bool $shared): Action
    {
        $texts = 'memberships::memberships.shared_address.'.($shared ? 'mark' : 'unmark');

        return Action::make($name)
            ->label(__($texts.'.label'))
            ->icon($shared ? 'heroicon-m-user-group' : 'heroicon-m-user')
            ->color('gray')
            // Both ways need the same
            ->authorize(self::MARK)
            ->visible(static fn (MemberModel $record): bool => $record->email_is_shared !== $shared)
            ->requiresConfirmation()
            ->modalDescription(__($texts.'.description'))
            ->successNotificationTitle(__($texts.'.done'))
            ->action(static function (MemberModel $record, Action $action, Component $livewire) use ($shared): void {
                SharedAddresses::mark([$record->id], $shared);
                $action->success();

                // The box of the form, which can only be read, shows what it was
                if ($livewire instanceof EditMember) {
                    $livewire->redirect(MemberResource::getUrl('edit', ['record' => $record]));
                }
            });
    }
}
