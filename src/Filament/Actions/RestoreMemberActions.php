<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Actions;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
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

    /** It says itself what became of them: Filament leaves out, and does not count, those that can no longer be chosen */
    public static function several(): RestoreBulkAction
    {
        return RestoreBulkAction::make()
            ->successNotification(null)
            ->failureNotification(null)
            ->using(static function (Collection $records, MemberRestorer $restorer, ListMembers $livewire): void {
                $actor = auth()->user();
                $ids = array_values(array_unique([
                    ...$records->map(static fn (mixed $record): string => $record instanceof MemberModel ? $record->id : '')->filter()->all(),
                    // Emptied since they were ticked. With «select all» there is only a list of those that are not, and
                    // how many there were
                    ...($livewire->isTrackingDeselectedTableRecords ? [] : array_filter($livewire->selectedTableRecords, is_string(...))),
                ]));

                self::tellOfSeveral(
                    $actor instanceof UserModel ? $restorer->restoreAll($ids, $actor) : array_fill_keys($ids, MemberRestorationOutcome::NotAllowed),
                    max(0, ($livewire->restoringSeveral ?? 0) - count($ids)),
                );
            });
    }

    /**
     * @param  array<string, MemberRestorationOutcome|null>  $outcomes
     * @param  int  $missing  chosen when the dialog was opened and not any more, nobody knows which
     */
    private static function tellOfSeveral(array $outcomes, int $missing): void
    {
        $notice = Notification::make();
        $counts = array_count_values(array_map(static fn (?MemberRestorationOutcome $outcome): string => $outcome->value ?? 'failed', $outcomes));
        $restored = $counts[MemberRestorationOutcome::Restored->value] ?? 0;
        unset($counts[MemberRestorationOutcome::Restored->value]);

        if ($missing > 0) {
            $counts['missing'] = $missing;
        }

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
            ->title(trans_choice(self::TEXTS.'several.restored', $restored, ['count' => $restored, 'total' => count($outcomes) + $missing]))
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
