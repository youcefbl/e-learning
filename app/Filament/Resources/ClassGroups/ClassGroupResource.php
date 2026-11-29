<?php

namespace App\Filament\Resources\ClassGroups;

use App\Filament\NavGroup;
use App\Filament\Resources\ClassGroups\Pages\CreateClassGroup;
use App\Filament\Resources\ClassGroups\Pages\EditClassGroup;
use App\Filament\Resources\ClassGroups\Pages\ListClassGroups;
use App\Filament\Resources\ClassGroups\RelationManagers\EnrollmentsRelationManager;
use App\Models\ClassGroup;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Groups (cohorts) of students following a course together; live classes and class chats attach to them. */
class ClassGroupResource extends Resource
{
    protected static ?string $model = ClassGroup::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Learning;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('Group');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Groups');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                Select::make('course_id')->label(__('Course'))->relationship('course', 'slug')
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->translate('title'))
                    ->searchable()->preload()->required(),
                TextInput::make('name')->label(__('Name'))->required()->maxLength(120)->placeholder(__('e.g. Saturday morning group')),
                Select::make('teacher_id')->label(__('Teacher'))->relationship('teacher', 'name', fn (Builder $query) => $query->role(User::ROLE_TEACHER))->searchable()->preload(),
                TextInput::make('capacity')->label(__('Places'))->integer()->minValue(1)->maxValue(1000),
                DatePicker::make('starts_on')->label(__('Starts on')),
                DatePicker::make('ends_on')->label(__('Ends on'))->afterOrEqual('starts_on'),
                Toggle::make('is_active')->label(__('Active'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['course', 'teacher'])->withCount('enrollments'))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('course_id')->label(__('Course'))->state(fn (ClassGroup $r) => $r->course->translate('title'))->wrap(),
                TextColumn::make('teacher.name')->label(__('Teacher'))->placeholder('—'),
                TextColumn::make('enrollments_count')->label(__('Students'))
                    ->formatStateUsing(fn ($state, ClassGroup $r) => $r->capacity ? "{$state} / {$r->capacity}" : (string) $state)
                    ->color(fn ($state, ClassGroup $r) => $r->capacity && $state >= $r->capacity ? 'danger' : null),
                TextColumn::make('starts_on')->label(__('Starts on'))->date()->placeholder('—'),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('course_id')->label(__('Course'))->relationship('course', 'slug')->getOptionLabelFromRecordUsing(fn ($record) => $record->translate('title')),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [EnrollmentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClassGroups::route('/'),
            'create' => CreateClassGroup::route('/create'),
            'edit' => EditClassGroup::route('/{record}/edit'),
        ];
    }
}
