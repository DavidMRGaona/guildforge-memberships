<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component as SchemaComponent;
use Livewire\Component;
use Modules\Memberships\Domain\Enums\RecordEmptyingOutcome;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberRecordEmptier;

/**
 * «Vaciar ficha» (memberships#145): takes the name and contact away from one record of a former member
 * when they ask for it, without waiting for the retention period. It is not undone, so a box must be
 * ticked, checked on the server too. With a membership that has not ended the dialog only says why not.
 */
final class EmptyRecordAction
{
    public const string NAME = 'emptyRecord';

    private const string TEXTS = 'memberships::memberships.empty_record.';

    public static function make(): Action
    {
        return Action::make(self::NAME)
            ->label(__(self::TEXTS.'label'))
            ->icon('heroicon-m-no-symbol')
            ->color('danger')
            ->authorize(self::NAME)
            ->requiresConfirmation()
            ->modalHeading(__(self::TEXTS.'heading'))
            ->modalDescription(__(self::TEXTS.'description'))
            ->modalSubmitActionLabel(__(self::TEXTS.'label'))
            ->modalSubmitAction(static fn (MemberModel $record): ?bool => $record->hasUnfinishedMembership() ? false : null)
            ->schema(static fn (MemberModel $record): array => self::dialog($record))
            ->action(static function (MemberModel $record, array $data, FormerMemberRecordEmptier $emptier, Component $livewire): void {
                // Without the box only a record that cannot be emptied gets this far, and it is told why
                $outcome = ($data['confirmation'] ?? false) === true
                    ? $emptier->empty($record->id, (string) auth()->id())
                    : RecordEmptyingOutcome::UnfinishedMembership;

                self::tell($outcome);

                // The form was filled with what is gone
                if ($outcome === RecordEmptyingOutcome::Emptied && $livewire instanceof EditMember) {
                    $livewire->redirect(MemberResource::getUrl('edit', ['record' => $record]));
                }
            });
    }

    /**
     * @return list<SchemaComponent>
     */
    private static function dialog(MemberModel $record): array
    {
        if ($record->hasUnfinishedMembership()) {
            return [
                Callout::make(__(self::TEXTS.'outcomes.unfinished_membership.title'))
                    ->description(__(self::TEXTS.'outcomes.unfinished_membership.body'))
                    ->danger(),
            ];
        }

        return [
            Callout::make(__(self::TEXTS.'check.heading'))
                ->description(__(self::TEXTS.'check.description'))
                ->warning(),
            Callout::make(__(self::TEXTS.'account.heading'))
                ->description(__(self::TEXTS.'account.description'))
                ->info()
                ->visible($record->user_id !== null),
            Checkbox::make('confirmation')
                ->label(__(self::TEXTS.'confirmation'))
                ->accepted()
                ->required(),
        ];
    }

    private static function tell(RecordEmptyingOutcome $outcome): void
    {
        $notice = Notification::make()
            ->title(__(self::TEXTS.'outcomes.'.$outcome->value.'.title'))
            ->body(__(self::TEXTS.'outcomes.'.$outcome->value.'.body'));

        $outcome === RecordEmptyingOutcome::Emptied
            ? $notice->success()->send()
            : $notice->danger()->persistent()->send();
    }
}
