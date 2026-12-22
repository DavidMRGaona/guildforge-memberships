<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\RelationManagers;

use App\Filament\Actions\RowDetailsAction;
use Carbon\Carbon;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Memberships\Application\Services\MembershipServiceInterface;
use Modules\Memberships\Domain\Enums\MembershipPeriodType;
use Modules\Memberships\Domain\Enums\MembershipStatus;
use Modules\Memberships\Domain\Exceptions\ChangedMeanwhileException;
use Modules\Memberships\Domain\Exceptions\MembershipHasPaymentsException;
use Modules\Memberships\Domain\Exceptions\MembershipNotFoundException;
use Modules\Memberships\Filament\Concerns\RefusesStaleDialogs;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Infrastructure\Services\MembershipSettingsReader;

class MembershipsRelationManager extends RelationManager
{
    use RefusesStaleDialogs;

    protected static string $relationship = 'memberships';

    protected function refusalTexts(): string
    {
        return 'memberships::memberships.relation_managers.memberships.refused';
    }

    /**
     * The memberships and payments of a blocked record can be read, not changed.
     */
    public function isReadOnly(): bool
    {
        $member = $this->getOwnerRecord();

        return ($member instanceof MemberModel && $member->isBlocked()) || parent::isReadOnly();
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('memberships::memberships.sections.memberships');
    }

    protected static function getModelLabel(): string
    {
        return __('memberships::memberships.model.membership.singular');
    }

    protected static function getPluralModelLabel(): string
    {
        return __('memberships::memberships.model.membership.plural');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('period_type')
                    ->label(__('memberships::memberships.fields.period_type'))
                    ->options([
                        MembershipPeriodType::CalendarYear->value => __('memberships::memberships.enums.membership_period_type.calendar_year'),
                        MembershipPeriodType::AcademicYear->value => __('memberships::memberships.enums.membership_period_type.academic_year'),
                        MembershipPeriodType::Rolling->value => __('memberships::memberships.enums.membership_period_type.rolling'),
                    ])
                    ->default(fn (MembershipSettingsReader $settings): string => $settings->defaultPeriodType()->value)
                    ->required()
                    ->native(false)
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => $this->calculateEndDate($get, $set)),

                DatePicker::make('start_date')
                    ->label(__('memberships::memberships.fields.start_date'))
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => $this->calculateEndDate($get, $set)),

                DatePicker::make('end_date')
                    ->label(__('memberships::memberships.fields.end_date'))
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->required()
                    ->after('start_date'),

                Select::make('status')
                    ->label(__('memberships::memberships.fields.status'))
                    ->options([
                        MembershipStatus::Pending->value => __('memberships::memberships.enums.membership_status.pending'),
                        MembershipStatus::Active->value => __('memberships::memberships.enums.membership_status.active'),
                        MembershipStatus::Expired->value => __('memberships::memberships.enums.membership_status.expired'),
                        MembershipStatus::Cancelled->value => __('memberships::memberships.enums.membership_status.cancelled'),
                    ])
                    ->default(MembershipStatus::Pending->value)
                    ->required()
                    ->native(false),

                Textarea::make('notes')
                    ->label(__('memberships::memberships.fields.notes'))
                    ->helperText(__('memberships::memberships.fields.notes_help'))
                    ->rows(3)
                    ->columnSpanFull(),
            ]);
    }

    private function calculateEndDate(Get $get, Set $set): void
    {
        $periodType = $get('period_type');
        $startDate = $get('start_date');

        if ($periodType === null || $startDate === null) {
            return;
        }

        $start = Carbon::parse($startDate);
        $academicStartMonth = app(MembershipSettingsReader::class)->academicStartMonth();

        $endDate = match ($periodType) {
            MembershipPeriodType::CalendarYear->value => $start->copy()->endOfYear(),
            MembershipPeriodType::AcademicYear->value => $this->calculateAcademicYearEnd($start, $academicStartMonth),
            MembershipPeriodType::Rolling->value => $start->copy()->addYear()->subDay(),
            default => null,
        };

        if ($endDate !== null) {
            $set('end_date', $endDate->format('Y-m-d'));
        }
    }

    private function calculateAcademicYearEnd(Carbon $start, int $academicStartMonth): Carbon
    {
        $year = $start->year;

        // If we're before the academic year starts, the year ends in the current year
        // If we're on or after the academic year starts, the year ends in the next year
        if ($start->month < $academicStartMonth) {
            $endYear = $year;
        } else {
            $endYear = $year + 1;
        }

        // Academic year ends the day before the start month of the next academic year
        return Carbon::createFromDate($endYear, $academicStartMonth, 1)->startOfDay()->subDay();
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('period_type')
                    ->label(__('memberships::memberships.fields.period_type'))
                    ->badge()
                    ->formatStateUsing(fn (MembershipPeriodType $state): string => $state->label())
                    ->sortable()
                    ->visibleFrom('sm'),

                TextColumn::make('start_date')
                    ->label(__('memberships::memberships.fields.start_date'))
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('end_date')
                    ->label(__('memberships::memberships.fields.end_date'))
                    ->date('d/m/Y')
                    ->sortable()
                    ->visibleFrom('sm'),

                TextColumn::make('status')
                    ->label(__('memberships::memberships.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (MembershipStatus $state): string => $state->label())
                    ->color(fn (MembershipStatus $state): string => $state->color())
                    ->sortable(),

                TextColumn::make('activated_at')
                    ->label(__('memberships::memberships.fields.activated_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable()
                    ->visibleFrom('xl'),
            ])
            ->defaultSort('start_date', 'desc')
            ->emptyStateDescription(__('memberships::memberships.relation_managers.memberships.empty_state_description'))
            ->headerActions([
                CreateAction::make()
                    ->label(__('memberships::memberships.pages.create_membership'))
                    ->modalHeading(__('memberships::memberships.pages.create_membership')),
            ])
            // One menu: two labelled actions made the table overflow its container
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    EditAction::make()
                        ->modalHeading(__('memberships::memberships.pages.edit_membership'))
                        ->beforeFormFilled($this->rememberWhatIsRead(...))
                        ->using(function (MembershipModel $record, array $data, EditAction $action): void {
                            try {
                                $this->updateMembership($record, $data);
                            } catch (MembershipNotFoundException) {
                                $this->tell('gone');
                                $action->cancel();
                            } catch (ChangedMeanwhileException) {
                                $this->tell('changed');
                                // The dialog stays open with what was written
                                $action->halt();
                            }
                        }),
                    // Its unpaid fees go with it; one that is paid stops it (memberships#119)
                    DeleteAction::make()
                        // It has no form to fill, so the hook is the one of its dialog opening
                        ->mountUsing($this->rememberWhatIsRead(...))
                        ->using(function (MembershipModel $record, MembershipServiceInterface $memberships, DeleteAction $action): bool {
                            try {
                                $memberships->delete($record->id, $this->read);
                            } catch (MembershipHasPaymentsException) {
                                return false;
                            } catch (ChangedMeanwhileException) {
                                $this->tell('changed_not_deleted');
                                $action->cancel();
                            }

                            return true;
                        })
                        ->failureNotification(fn (Notification $notification): Notification => $notification
                            ->title(__('memberships::memberships.relation_managers.memberships.has_payments_title'))
                            ->body(__('memberships::memberships.relation_managers.memberships.has_payments_body'))
                            ->persistent()),
                ]),
            ]);
    }

    /**
     * Never over what somebody else changed since the form was opened: it would bring back a cancelled
     * membership, or the years the concept of its payments names.
     *
     * @param  array<string, mixed>  $data
     */
    private function updateMembership(MembershipModel $record, array $data): void
    {
        DB::transaction(function () use ($record, $data): void {
            MembershipModel::lockUnchanged($record->id, (string) $this->read);

            if (! MembershipModel::query()->whereKey($record->id)->exists()) {
                throw MembershipNotFoundException::notFoundById($record->id);
            }

            $record->refresh()->update($data);
        });
    }
}
