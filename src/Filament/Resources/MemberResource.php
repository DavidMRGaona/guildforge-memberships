<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Resources;

use App\Filament\Actions\RowDetailsAction;
use App\Filament\Resources\BaseResource;
use App\Filament\Support\PanelNavigationGroup;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Filament\Actions\CorrectLeavingDayAction;
use Modules\Memberships\Filament\Actions\EmptyRecordAction;
use Modules\Memberships\Filament\Actions\ReactivateMemberAction;
use Modules\Memberships\Filament\Actions\RestoreMemberActions;
use Modules\Memberships\Filament\Actions\SharedAddressActions;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\CreateMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\ListMembers;
use Modules\Memberships\Filament\Support\FormerMemberTexts;
use Modules\Memberships\Filament\Support\LeavingDayFields;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Scopes\WithoutBlockedMembers;
use Modules\Memberships\Infrastructure\Services\CalendarDate;

class MemberResource extends BaseResource
{
    public const string BLOCKED_FILTER = 'blocked';

    /** The values of that filter; without one the blocked records are left out */
    public const string BLOCKED_ONLY = '1';

    public const string BLOCKED_TOO = '0';

    public const string ESTIMATED_DAY_ONLY = 'estimated_day';

    protected static ?string $model = MemberModel::class;

    // Titles a result (and the list the search falls back to) by the member's full name
    protected static ?string $recordTitleAttribute = 'full_name';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 10;

    public static function getNavigationGroup(): string
    {
        return PanelNavigationGroup::Association->getLabel();
    }

    public static function getNavigationLabel(): string
    {
        return __('memberships::memberships.navigation.members');
    }

    public static function getModelLabel(): string
    {
        return __('memberships::memberships.model.member.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('memberships::memberships.model.member.plural');
    }

    /**
     * The records of members who left, and deleted ones, only for whoever may see blocked records
     * (memberships#122): the list shows them with its filter and they open read-only, so they can be
     * reactivated or restored. For anybody else they do not exist.
     *
     * @return Builder<MemberModel>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<MemberModel> $query */
        $query = parent::getEloquentQuery();

        return self::seesBlocked()
            ? $query->withoutGlobalScopes([SoftDeletingScope::class, WithoutBlockedMembers::class])
            : $query;
    }

    public static function seesBlocked(): bool
    {
        return auth()->user()?->can('viewBlocked', MemberModel::class) ?? false;
    }

    /**
     * The panel search (memberships#110) looks at what the list's search looks at, plus the
     * surnames apart from the first name. Members are personal data: it runs on
     * getEloquentQuery() and needs viewAny, exactly like the list.
     *
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['first_name', 'last_name', 'member_number', 'email'];
    }

    /**
     * Blocked records stay out of the panel search, whoever searches: the list hides them unless its
     * filter is on, so a result would lead to an empty list.
     *
     * @return Builder<MemberModel>
     */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        /** @var Builder<MemberModel> $query */
        $query = parent::getGlobalSearchEloquentQuery();

        return (new WithoutBlockedMembers)->leaveOut($query);
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof MemberModel) {
            return [];
        }

        return [
            __('memberships::memberships.fields.member_number') => $record->member_number,
            __('memberships::memberships.fields.status') => $record->status->label(),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            // A blocked record can be read, not changed: reactivate or restore it first
            ->disabled(fn (?MemberModel $record): bool => $record?->isBlocked() ?? false)
            ->components([
                Section::make(__('memberships::memberships.sections.personal_data'))
                    ->schema([
                        TextInput::make('first_name')
                            ->label(__('memberships::memberships.fields.first_name'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('last_name')
                            ->label(__('memberships::memberships.fields.last_name'))
                            ->required()
                            ->maxLength(255),

                        DatePicker::make('birth_date')
                            ->label(__('memberships::memberships.fields.birth_date'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->nullable(),

                        Select::make('member_type')
                            ->label(__('memberships::memberships.fields.member_type'))
                            ->options([
                                MemberType::Regular->value => __('memberships::memberships.enums.member_type.regular'),
                                MemberType::Student->value => __('memberships::memberships.enums.member_type.student'),
                                MemberType::Senior->value => __('memberships::memberships.enums.member_type.senior'),
                                MemberType::Honorary->value => __('memberships::memberships.enums.member_type.honorary'),
                                MemberType::Founder->value => __('memberships::memberships.enums.member_type.founder'),
                            ])
                            ->default(MemberType::Regular->value)
                            ->required()
                            ->native(false),
                    ])
                    ->columns(2),

                Section::make(__('memberships::memberships.sections.contact_data'))
                    ->schema([
                        TextInput::make('email')
                            ->label(__('memberships::memberships.fields.email'))
                            ->email()
                            ->maxLength(255)
                            ->nullable(),

                        TextInput::make('phone')
                            ->label(__('memberships::memberships.fields.phone'))
                            ->tel()
                            ->maxLength(20)
                            ->nullable(),

                        Checkbox::make('email_is_shared')
                            ->label(__('memberships::memberships.fields.email_is_shared'))
                            ->helperText(__('memberships::memberships.fields.email_is_shared_help'))
                            ->columnSpanFull(),

                        Textarea::make('address')
                            ->label(__('memberships::memberships.fields.address'))
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Section::make(__('memberships::memberships.sections.status'))
                    ->schema([
                        Select::make('status')
                            ->label(__('memberships::memberships.fields.status'))
                            ->options([
                                MemberStatus::Active->value => __('memberships::memberships.enums.member_status.active'),
                                MemberStatus::Inactive->value => __('memberships::memberships.enums.member_status.inactive'),
                                MemberStatus::Suspended->value => __('memberships::memberships.enums.member_status.suspended'),
                                MemberStatus::Expelled->value => __('memberships::memberships.enums.member_status.expelled'),
                            ])
                            ->default(MemberStatus::Active->value)
                            ->required()
                            ->native(false)
                            ->live()
                            ->helperText(__('memberships::memberships.fields.status_help')),

                        ...self::leavingFields(),

                        Select::make('user_id')
                            ->label(__('memberships::memberships.fields.user_id'))
                            ->relationship('user', 'name')
                            ->searchable()
                            ->nullable()
                            ->helperText(__('memberships::memberships.fields.user_id_help')),

                        DateTimePicker::make('joined_at')
                            ->label(__('memberships::memberships.fields.joined_at'))
                            ->native(false)
                            ->displayFormat('d/m/Y H:i')
                            ->default(now())
                            ->required(),

                        Textarea::make('notes')
                            ->label(__('memberships::memberships.fields.notes'))
                            ->helperText(__('memberships::memberships.fields.notes_help'))
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
            ]);
    }

    /**
     * The day they left, asked when the status says so. One so old that the retention period is over
     * makes the next nightly run anonymize the record, which is not undone: a box says so.
     *
     * @return list<Component>
     */
    private static function leavingFields(): array
    {
        $left = static fn (Get $get): bool => MemberStatus::tryFrom((string) $get('status'))?->hasLeft() ?? false;

        return [
            LeavingDayFields::day(static fn (Get $get): ?string => LeavingDayFields::typedDay($get, 'joined_at'))
                ->helperText(static fn (?MemberModel $record): string => __($record?->isLeavingDayEstimated() === true
                    ? 'memberships::memberships.fields.left_on_estimated_help'
                    : 'memberships::memberships.fields.left_on_help'))
                ->placeholder(static fn (): string => CalendarDate::today()->format('d/m/Y'))
                // A record that left before the day was kept shows the one that counts
                ->afterStateHydrated(function (DatePicker $component, ?string $state, ?MemberModel $record): void {
                    if (blank($state) && $record?->isBlocked() === true) {
                        $component->state($record->leftOn()?->format('Y-m-d'));
                    }
                })
                ->visible($left),

            LeavingDayFields::retentionOver()
                ->visible(static fn (Get $get, ?MemberModel $record): bool => $left($get)
                    && $record?->isBlocked() !== true
                    && LeavingDayFields::mayBeOver($get))
                ->dehydrated(false),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('member_number')
                    ->label(__('memberships::memberships.fields.member_number'))
                    ->wrapHeader()
                    ->searchable()
                    ->sortable()
                    ->visibleFrom('sm'),

                TextColumn::make('full_name')
                    ->label(__('memberships::memberships.fields.full_name'))
                    ->wrapHeader()
                    ->searchable(['first_name', 'last_name'])
                    ->wrap()
                    ->sortable(query: fn ($query, $direction) => $query->orderBy('first_name', $direction)
                        ->orderBy('last_name', $direction)),

                TextColumn::make('email')
                    ->label(__('memberships::memberships.fields.email'))
                    ->searchable()
                    ->toggleable()
                    // At lg the fixed sidebar leaves no more room than at md
                    ->visibleFrom('xl'),

                TextColumn::make('member_type')
                    ->label(__('memberships::memberships.fields.member_type'))
                    ->wrapHeader()
                    ->badge()
                    ->formatStateUsing(fn (MemberType $state): string => $state->label())
                    ->color(fn (MemberType $state): string => $state->color())
                    ->visibleFrom('md'),

                TextColumn::make('status')
                    ->label(__('memberships::memberships.fields.status'))
                    ->badge()
                    // A deleted record keeps its status, which would read as if it were in force
                    ->formatStateUsing(fn (MemberStatus $state, MemberModel $record): string => match (true) {
                        $record->anonymized_at !== null => __('memberships::memberships.status.anonymized'),
                        $record->trashed() => __('memberships::memberships.status.deleted'),
                        default => $state->label(),
                    })
                    ->color(fn (MemberStatus $state, MemberModel $record): string => $record->trashed() || $record->anonymized_at !== null ? 'gray' : $state->color()),

                TextColumn::make('joined_at')
                    ->label(__('memberships::memberships.fields.joined_at'))
                    ->date('d/m/Y')
                    ->sortable()
                    ->visibleFrom('2xl'),

                TextColumn::make('left_on')
                    ->label(__('memberships::memberships.fields.left_on'))
                    ->state(fn (MemberModel $record): ?string => $record->leftOn()?->format('Y-m-d'))
                    ->date('d/m/Y')
                    ->description(static fn (MemberModel $record): ?string => $record->isLeavingDayEstimated()
                        ? (string) __('memberships::memberships.status.estimated_day')
                        : null)
                    ->placeholder('—')
                    ->visible(fn (): bool => self::seesBlocked())
                    ->visibleFrom('2xl'),

                TextColumn::make('created_at')
                    ->label(__('memberships::memberships.fields.created_at'))
                    ->dateTime('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('member_type')
                    ->label(__('memberships::memberships.filters.member_type'))
                    ->options([
                        MemberType::Regular->value => __('memberships::memberships.enums.member_type.regular'),
                        MemberType::Student->value => __('memberships::memberships.enums.member_type.student'),
                        MemberType::Senior->value => __('memberships::memberships.enums.member_type.senior'),
                        MemberType::Honorary->value => __('memberships::memberships.enums.member_type.honorary'),
                        MemberType::Founder->value => __('memberships::memberships.enums.member_type.founder'),
                    ]),

                SelectFilter::make('status')
                    ->label(__('memberships::memberships.filters.status'))
                    ->options([
                        MemberStatus::Active->value => __('memberships::memberships.enums.member_status.active'),
                        MemberStatus::Suspended->value => __('memberships::memberships.enums.member_status.suspended'),
                    ]),

                // Blocked records are never in the list unless asked for, even for whoever may see them
                SelectFilter::make(self::BLOCKED_FILTER)
                    ->label(__('memberships::memberships.filters.blocked'))
                    ->placeholder(__('memberships::memberships.filters.blocked_without'))
                    ->options([
                        self::BLOCKED_ONLY => __('memberships::memberships.filters.blocked_only'),
                        // Among them, and not a filter of its own: with this one off it would find none
                        self::ESTIMATED_DAY_ONLY => __('memberships::memberships.filters.blocked_estimated_day'),
                        self::BLOCKED_TOO => __('memberships::memberships.filters.blocked_with'),
                    ])
                    ->query(static fn (Builder $query, array $data): Builder => match ((string) ($data['value'] ?? '')) {
                        self::BLOCKED_ONLY => $query->tap(static fn (Builder $query) => WithoutBlockedMembers::only($query->getQuery())),
                        self::ESTIMATED_DAY_ONLY => $query->tap(static fn (Builder $query) => MemberModel::onlyEstimatedLeavingDays($query->getQuery())),
                        self::BLOCKED_TOO => $query,
                        default => (new WithoutBlockedMembers)->leaveOut($query),
                    })
                    ->visible(fn (): bool => self::seesBlocked()),
            ])
            // One menu: three labelled actions made the table overflow its container
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    ViewAction::make()
                        ->hidden(fn (MemberModel $record): bool => $record->isBlocked()),
                    // A blocked record opens read-only: its memberships and payments stay readable
                    EditAction::make()
                        ->label(fn (MemberModel $record): ?string => $record->isBlocked()
                            ? (string) __('memberships::memberships.actions.view_blocked')
                            : null)
                        ->icon(fn (MemberModel $record): ?string => $record->isBlocked() ? 'heroicon-m-eye' : null),
                    DeleteAction::make()
                        ->modalDescription(static fn (FormerMemberTexts $texts): string => $texts->leaving('delete_description'))
                        ->hidden(fn (MemberModel $record): bool => $record->isBlocked()),
                    RestoreMemberActions::one(),
                    ReactivateMemberAction::make(),
                    CorrectLeavingDayAction::make(),
                    ...SharedAddressActions::make(),
                    EmptyRecordAction::make(),
                ])
                    // The default width cuts the labels of the shared address
                    ->dropdownWidth(Width::ExtraSmall),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->modalDescription(static fn (FormerMemberTexts $texts): string => $texts->leaving('delete_description')),
                    RestoreMemberActions::several()
                        ->hidden(fn (ListMembers $livewire): bool => blank($livewire->getTableFilterState(self::BLOCKED_FILTER)['value'] ?? null)),
                ]),
            ])
            // Nothing to do with an anonymized one
            ->checkIfRecordIsSelectableUsing(fn (MemberModel $record): bool => $record->anonymized_at === null)
            ->defaultSort('joined_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMembers::route('/'),
            'create' => CreateMember::route('/create'),
            'edit' => EditMember::route('/{record}/edit'),
        ];
    }
}
