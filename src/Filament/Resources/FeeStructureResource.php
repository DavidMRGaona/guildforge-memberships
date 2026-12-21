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
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Memberships\Domain\Enums\MembershipPeriodType;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Filament\Resources\FeeStructureResource\Pages\CreateFeeStructure;
use Modules\Memberships\Filament\Resources\FeeStructureResource\Pages\EditFeeStructure;
use Modules\Memberships\Filament\Resources\FeeStructureResource\Pages\ListFeeStructures;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\FeeStructureModel;
use Modules\Memberships\Infrastructure\Services\CalendarDate;

class FeeStructureResource extends BaseResource
{
    protected static ?string $model = FeeStructureModel::class;

    // Fee structures have no name to search: they are told apart by member type, period and amount
    protected static bool $isGloballySearchable = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-currency-euro';

    protected static ?int $navigationSort = 1;

    public static function getNavigationGroup(): string
    {
        return PanelNavigationGroup::Association->getLabel();
    }

    public static function getNavigationParentItem(): string
    {
        return MemberResource::getNavigationLabel();
    }

    public static function getNavigationLabel(): string
    {
        return __('memberships::memberships.navigation.fee_structures');
    }

    public static function getModelLabel(): string
    {
        return __('memberships::memberships.model.fee_structure.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('memberships::memberships.model.fee_structure.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('memberships::memberships.sections.fee_structure_data'))
                    ->schema([
                        Select::make('member_type')
                            ->label(__('memberships::memberships.fields.member_type'))
                            ->options([
                                MemberType::Regular->value => __('memberships::memberships.enums.member_type.regular'),
                                MemberType::Student->value => __('memberships::memberships.enums.member_type.student'),
                                MemberType::Senior->value => __('memberships::memberships.enums.member_type.senior'),
                                MemberType::Honorary->value => __('memberships::memberships.enums.member_type.honorary'),
                                MemberType::Founder->value => __('memberships::memberships.enums.member_type.founder'),
                            ])
                            ->required()
                            ->native(false),

                        Select::make('period_type')
                            ->label(__('memberships::memberships.fields.period_type'))
                            ->options([
                                MembershipPeriodType::CalendarYear->value => __('memberships::memberships.enums.membership_period_type.calendar_year'),
                                MembershipPeriodType::AcademicYear->value => __('memberships::memberships.enums.membership_period_type.academic_year'),
                                MembershipPeriodType::Rolling->value => __('memberships::memberships.enums.membership_period_type.rolling'),
                            ])
                            ->required()
                            ->native(false),

                        TextInput::make('amount')
                            ->label(__('memberships::memberships.fields.amount'))
                            ->numeric()
                            ->required()
                            ->minValue(0)
                            ->step(0.01)
                            ->prefix('€')
                            ->rules(['regex:/^\d+(\.\d{1,2})?\z/']),

                        TextInput::make('currency')
                            ->label(__('memberships::memberships.fields.currency'))
                            ->default('EUR')
                            ->required()
                            ->maxLength(3)
                            // An ISO 4217 code, kept in capitals: the fee schedule refuses any other
                            ->rules(['regex:/\A[A-Za-z]{3}\z/'])
                            ->validationMessages(['regex' => __('memberships::memberships.fields.currency_invalid')])
                            ->dehydrateStateUsing(static fn (?string $state): ?string => $state === null ? null : strtoupper($state))
                            ->helperText(__('memberships::memberships.fields.currency_help')),
                    ])
                    ->columns(2),

                Section::make(__('memberships::memberships.sections.validity'))
                    ->schema([
                        DatePicker::make('valid_from')
                            ->label(__('memberships::memberships.fields.valid_from'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->default(fn (): string => CalendarDate::today()->format('Y-m-d')),

                        DatePicker::make('valid_until')
                            ->label(__('memberships::memberships.fields.valid_until'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->after('valid_from')
                            ->nullable()
                            ->helperText(__('memberships::memberships.fields.valid_until_help')),

                        Checkbox::make('is_default')
                            ->label(__('memberships::memberships.fields.is_default'))
                            ->helperText(__('memberships::memberships.fields.is_default_help'))
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Section::make(__('memberships::memberships.sections.additional_info'))
                    ->schema([
                        Textarea::make('description')
                            ->label(__('memberships::memberships.fields.description'))
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('member_type')
                    ->label(__('memberships::memberships.fields.member_type'))
                    ->badge()
                    ->formatStateUsing(fn (MemberType $state): string => $state->label())
                    ->color(fn (MemberType $state): string => $state->color())
                    ->sortable(),

                TextColumn::make('period_type')
                    ->label(__('memberships::memberships.fields.period_type'))
                    ->badge()
                    ->formatStateUsing(fn (MembershipPeriodType $state): string => $state->label())
                    ->sortable()
                    // At lg the fixed sidebar leaves no more room than at md
                    ->visibleFrom('xl'),

                TextColumn::make('amount')
                    ->label(__('memberships::memberships.fields.amount'))
                    ->money(fn ($record): string => $record->currency ?? 'EUR')
                    ->sortable(),

                TextColumn::make('valid_from')
                    ->label(__('memberships::memberships.fields.valid_from'))
                    ->date('d/m/Y')
                    ->sortable()
                    ->visibleFrom('md'),

                TextColumn::make('valid_until')
                    ->label(__('memberships::memberships.fields.valid_until'))
                    ->date('d/m/Y')
                    ->sortable()
                    ->placeholder(__('memberships::memberships.status.indefinite'))
                    ->visibleFrom('2xl'),

                IconColumn::make('is_default')
                    ->label(__('memberships::memberships.fields.is_default'))
                    ->boolean()
                    ->sortable()
                    ->visibleFrom('sm'),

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

                SelectFilter::make('period_type')
                    ->label(__('memberships::memberships.filters.period_type'))
                    ->options([
                        MembershipPeriodType::CalendarYear->value => __('memberships::memberships.enums.membership_period_type.calendar_year'),
                        MembershipPeriodType::AcademicYear->value => __('memberships::memberships.enums.membership_period_type.academic_year'),
                        MembershipPeriodType::Rolling->value => __('memberships::memberships.enums.membership_period_type.rolling'),
                    ]),
            ])
            // One menu: two labelled actions made the table overflow its container
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('valid_from', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFeeStructures::route('/'),
            'create' => CreateFeeStructure::route('/create'),
            'edit' => EditFeeStructure::route('/{record}/edit'),
        ];
    }
}
