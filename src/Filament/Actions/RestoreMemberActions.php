<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Actions;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Notifications\Notification;
use Livewire\Component;
use Modules\Memberships\Domain\Enums\MemberRestorationOutcome;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\ListMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\MemberRestorer;

/**
 * Filament's «Restaurar», one or several, through MemberRestorer (memberships#161): Filament would save the copy
 * of the record it read before. What stays deleted is said, with why.
 */
final class RestoreMemberActions
{
    private const string TEXTS = 'memberships::memberships.restore_record.';

    public static function one(): RestoreAction
    {
        return RestoreAction::make()
            ->using(static function (MemberModel $record, MemberRestorer $restorer, Component $livewire): bool {
                $actor = auth()->user();
                $outcome = $actor instanceof UserModel ? $restorer->restore($record->id, $actor) : MemberRestorationOutcome::NotAllowed;

                if ($outcome !== MemberRestorationOutcome::Restored) {
                    self::tell($outcome);
                }

                // The form was filled with the record as it was
                if ($livewire instanceof EditMember) {
                    $livewire->redirect($outcome === MemberRestorationOutcome::Gone
                        ? MemberResource::getUrl('index')
                        : MemberResource::getUrl('edit', ['record' => $record]));
                }

                return $outcome === MemberRestorationOutcome::Restored;
            });
    }

    /**
     * Those there were when the dialog was opened, never the ones Filament finds when it is confirmed: somebody may have
     * deleted, emptied or restored others meanwhile (memberships#165). It says itself what became of each one.
     */
    public static function several(): RestoreBulkAction
    {
        return RestoreBulkAction::make()
            ->successNotification(null)
            ->failureNotification(null)
            ->using(static function (MemberRestorer $restorer, ListMembers $livewire): void {
                $actor = auth()->user();
                $deleted = $livewire->restoringSeveral ?? [];
                $others = $livewire->alsoChosen;

                if (! $actor instanceof UserModel) {
                    self::tellOfSeveral([MemberRestorationOutcome::NotAllowed->value => count($deleted) + count($others)]);

                    return;
                }

                self::tellOfSeveral(array_count_values([
                    ...array_map(static fn (?MemberRestorationOutcome $outcome): string => match ($outcome) {
                        null => 'failed',
                        // It was deleted when the dialog was opened
                        MemberRestorationOutcome::NotDeleted => 'already_restored',
                        default => $outcome->value,
                    }, array_values($restorer->restoreAll($deleted, $actor))),
                    // Deleted, or out of the list, since it was chosen
                    ...array_map(static fn (?MemberRestorationOutcome $why): string => $why->value ?? 'changed', array_values($restorer->whyNotEach($others, $actor))),
                ]));
            });
    }

    /** @param  array<string, int>  $counts  how many by the key of what is said of them */
    private static function tellOfSeveral(array $counts): void
    {
        $notice = Notification::make();
        $total = array_sum($counts);
        $restored = $counts[MemberRestorationOutcome::Restored->value] ?? 0;
        unset($counts[MemberRestorationOutcome::Restored->value]);

        if ($counts === [] && $restored > 0) {
            $notice->title(__('filament-actions::restore.multiple.notifications.restored.title'))->success()->send();

            return;
        }

        $why = array_map(
            static fn (string $outcome, int $count): string => trans_choice(self::TEXTS."several.{$outcome}", $count, ['count' => $count]),
            array_keys($counts),
            $counts,
        );
        $notice
            ->title(trans_choice(self::TEXTS.'several.restored', $restored, ['count' => $restored, 'total' => $total]))
            ->body(implode('<br>', $why))
            ->persistent();

        ($restored > 0 ? $notice->warning() : $notice->danger())->send();
    }

    public static function tell(MemberRestorationOutcome $outcome): void
    {
        Notification::make()
            ->title(__(self::TEXTS."one.{$outcome->value}.title"))
            ->body(__(self::TEXTS."one.{$outcome->value}.body"))
            ->danger()
            ->persistent()
            ->send();
    }
}
