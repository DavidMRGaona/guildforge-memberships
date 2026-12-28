<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Actions;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component as SchemaComponent;
use Filament\Support\Enums\Width;
use Modules\Memberships\Domain\Enums\LeavingDayCorrectionOutcome;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\ListMembers;
use Modules\Memberships\Filament\Support\LeavingDayFields;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\LeavingDayCorrector;
use Modules\Memberships\Infrastructure\Services\CalendarDate;

/**
 * «Corregir la fecha de baja» (memberships#154): the real day of somebody who left, on their blocked record,
 * without bringing them back. The dialog says whether the day it has is real or estimated. An estimated one is
 * never filled in: saving makes it real, so somebody has to write it, also when it was right.
 */
final class CorrectLeavingDayAction
{
    public const string NAME = 'correctLeavingDay';

    private const string TEXTS = 'memberships::memberships.correct_leaving_day.';

    public static function make(): Action
    {
        return Action::make(self::NAME)
            ->label(__(self::TEXTS.'label'))
            ->icon('heroicon-m-calendar-days')
            ->color('gray')
            ->authorize(self::NAME)
            ->modalWidth(Width::Large)
            ->modalDescription(__(self::TEXTS.'description'))
            ->modalSubmitActionLabel(__(self::TEXTS.'submit'))
            ->fillForm(static fn (MemberModel $record): array => [LeavingDayFields::DAY => $record->realLeavingDay()?->format('Y-m-d')])
            ->schema(static fn (MemberModel $record): array => self::dialog($record))
            ->action(static function (MemberModel $record, array $data, LeavingDayCorrector $corrector, EditMember|ListMembers $livewire): void {
                $actor = auth()->user();
                $outcome = $actor instanceof UserModel
                    ? $corrector->correct(
                        $record->id,
                        CalendarDate::parse((string) $data[LeavingDayFields::DAY]),
                        ($data[LeavingDayFields::RETENTION_OVER] ?? false) === true,
                        $livewire->realDayWhenOpened(),
                        $actor,
                    )
                    : LeavingDayCorrectionOutcome::NotAllowed;

                self::tell($outcome);

                // The form was filled with the day as it was
                if ($livewire instanceof EditMember) {
                    $livewire->redirect($outcome === LeavingDayCorrectionOutcome::Gone
                        ? MemberResource::getUrl('index')
                        : MemberResource::getUrl('edit', ['record' => $record]));
                }
            });
    }

    /**
     * @return list<SchemaComponent>
     */
    private static function dialog(MemberModel $record): array
    {
        $texts = self::TEXTS.($record->isLeavingDayEstimated() ? 'estimated' : 'real');
        $callout = Callout::make(__("{$texts}.heading", ['day' => $record->leftOn()?->format('d/m/Y')]))
            ->description(__("{$texts}.description"));

        return [
            $record->isLeavingDayEstimated() ? $callout->warning() : $callout->info(),
            LeavingDayFields::day(static fn (): string => CalendarDate::of($record->joined_at)->format('Y-m-d'))
                ->required(),
            LeavingDayFields::retentionOver(),
        ];
    }

    public static function tell(LeavingDayCorrectionOutcome $outcome): void
    {
        $notice = Notification::make()
            ->title(__(self::TEXTS."outcomes.{$outcome->value}.title"))
            ->body(__(self::TEXTS."outcomes.{$outcome->value}.body"));

        $outcome === LeavingDayCorrectionOutcome::Corrected
            ? $notice->success()->send()
            : $notice->danger()->persistent()->send();
    }
}
