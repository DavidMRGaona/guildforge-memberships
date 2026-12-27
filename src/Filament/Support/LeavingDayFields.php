<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Support;

use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Utilities\Get;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberRetention;
use Modules\Memberships\Infrastructure\Services\CalendarDate;
use Modules\Memberships\Infrastructure\Services\LeavingDayRule;

/** The day somebody left, as the member's form and the dialog that corrects it (memberships#154) both ask for it. */
final class LeavingDayFields
{
    public const string DAY = 'left_on';

    public const string RETENTION_OVER = 'retention_over';

    /** @param  Closure  $joinedOn  gives the day they joined, `Y-m-d`, or an empty text when there is none */
    public static function day(Closure $joinedOn): DatePicker
    {
        return DatePicker::make(self::DAY)
            ->label(__('memberships::memberships.fields.left_on'))
            ->native(false)
            ->displayFormat('d/m/Y')
            // Open, it covers the box that the day may bring
            ->closeOnDateSelection()
            ->maxDate(static fn (): string => LeavingDayRule::latest())
            ->rule(static fn (DatePicker $component): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($component, $joinedOn): void {
                $joined = $component->evaluate($joinedOn);

                if (is_string($value) && is_string($joined) && $joined !== '' && LeavingDayRule::isBeforeJoining(substr($value, 0, 10), $joined)) {
                    $fail(__('memberships::memberships.fields.left_on_before_joining'));
                }
            })
            ->live();
    }

    /** A day so old that the next nightly run anonymizes the record, or may do it, which is not undone: the box says so */
    public static function retentionOver(): Checkbox
    {
        return Checkbox::make(self::RETENTION_OVER)
            ->label(static fn (FormerMemberTexts $texts): string => $texts->retentionOver())
            ->visible(self::mayBeOver(...))
            ->accepted()
            ->validationMessages(['accepted' => __('memberships::memberships.fields.retention_over_required')])
            ->columnSpanFull();
    }

    public static function mayBeOver(Get $get): bool
    {
        $day = $get(self::DAY);

        return is_string($day) && $day !== '' && app(FormerMemberRetention::class)->isOverOrUnknown(CalendarDate::parse($day));
    }
}
