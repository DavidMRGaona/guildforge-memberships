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
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\CreateMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\ListMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;

class MemberResource extends BaseResource
{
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
     * Deleted members stay reachable (list filter, read-only record page) so they can be restored.
     *
     * @return Builder<MemberModel>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<MemberModel> $query */
        $query = parent::getEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);

        return $query;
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
     * Deleted members stay out of the panel search: the list hides them unless its filter is on,
     * so a result would lead to an empty list.
     *
     * @return Builder<MemberModel>
     */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        /** @var Builder<MemberModel> $query */
        $query = parent::getGlobalSearchEloquentQuery();

        return $query->withoutTrashed();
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
            // A deleted member can be read, not changed: restore it first
            ->disabled(fn (?MemberModel $record): bool => $record?->trashed() ?? false)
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
                            ->native(false),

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
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('member_number')
                    ->label(__('memberships::memberships.fields.member_number'))
                    ->searchable()
                    ->sortable()
                    ->visibleFrom('sm'),

                TextColumn::make('full_name')
                    ->label(__('memberships::memberships.fields.full_name'))
                    ->searchable(['first_name', 'last_name'])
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
                    ->badge()
                    ->formatStateUsing(fn (MemberType $state): string => $state->label())
                    ->color(fn (MemberType $state): string => $state->color())
                    ->visibleFrom('md'),

                TextColumn::make('status')
                    ->label(__('memberships::memberships.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (MemberStatus $state): string => $state->label())
                    ->color(fn (MemberStatus $state): string => $state->color()),

                TextColumn::make('joined_at')
                    ->label(__('memberships::memberships.fields.joined_at'))
                    ->date('d/m/Y')
                    ->sortable()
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
                        MemberStatus::Inactive->value => __('memberships::memberships.enums.member_status.inactive'),
                        MemberStatus::Suspended->value => __('memberships::memberships.enums.member_status.suspended'),
                        MemberStatus::Expelled->value => __('memberships::memberships.enums.member_status.expelled'),
                    ]),

                TrashedFilter::make()
                    ->label(__('memberships::memberships.filters.trashed')),
            ])
            // One menu: three labelled actions made the table overflow its container
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    ViewAction::make()
                        ->hidden(fn (MemberModel $record): bool => $record->trashed()),
                    // A deleted member opens read-only: its memberships and payments stay readable
                    EditAction::make()
                        ->label(fn (MemberModel $record): ?string => $record->trashed()
                            ? (string) __('memberships::memberships.actions.view_deleted')
                            : null)
                        ->icon(fn (MemberModel $record): ?string => $record->trashed() ? 'heroicon-m-eye' : null),
                    DeleteAction::make(),
                    RestoreAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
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
