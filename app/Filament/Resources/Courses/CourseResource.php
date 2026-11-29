<?php

namespace App\Filament\Resources\Courses;

use App\Enums\CourseLevel;
use App\Enums\CourseStatus;
use App\Filament\NavGroup;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Models\Course;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/** Back office: review queue, publishing, archiving. Teachers build courses in the app. */
class CourseResource extends Resource
{
    protected static ?string $model = Course::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Learning;

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('Course');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Courses');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Course::query()->where('status', CourseStatus::Review)->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('Waiting for review');
    }

    public static function form(Schema $schema): Schema
    {
        $locales = config('taalim.locales');

        return $schema->components([
            Section::make()->columns(3)->columnSpanFull()->schema([
                Select::make('status')->label(__('Status'))->options(CourseStatus::class)->required()->disabled(),
                Select::make('level')->label(__('Level'))->options(CourseLevel::class)->required(),
                Select::make('language')->label(__('Course language'))->options(collect($locales)->map(fn ($l) => $l['name']))->required(),
                Select::make('owner_id')->label(__('Main teacher'))
                    ->relationship('owner', 'name', fn (Builder $query) => $query->role(User::ROLE_TEACHER))
                    ->searchable()->preload()->required(),
                Select::make('teachers')->label(__('Teachers'))
                    ->relationship('teachers', 'name', fn (Builder $query) => $query->role(User::ROLE_TEACHER))
                    ->multiple()->preload()->columnSpan(2),
            ]),
            Tabs::make('texts')->columnSpanFull()->tabs(collect($locales)->map(fn ($l, $code) => Tab::make($l['name'])->schema([
                TextInput::make("title.{$code}")->label(__('Title'))->maxLength(160)->extraInputAttributes(['dir' => $l['dir']]),
                Textarea::make("summary.{$code}")->label(__('Summary'))->rows(2)->maxLength(300)->extraInputAttributes(['dir' => $l['dir']]),
                Textarea::make("description.{$code}")->label(__('Description'))->rows(6)->extraInputAttributes(['dir' => $l['dir']]),
            ]))->values()->all()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('owner'))
            ->columns([
                TextColumn::make('title')->label(__('Title'))
                    ->state(fn (Course $r) => $r->translate('title'))
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereRaw('title::text ILIKE ?', ['%'.$search.'%']))
                    ->wrap(),
                TextColumn::make('owner.name')->label(__('Teacher'))->searchable(),
                TextColumn::make('status')->label(__('Status'))->badge(),
                TextColumn::make('level')->label(__('Level'))->badge()->color('gray'),
                TextColumn::make('language')->label(__('Language'))->formatStateUsing(fn ($state) => config("taalim.locales.{$state}.name")),
                TextColumn::make('lessons_count')->label(__('Lessons'))->numeric(),
                TextColumn::make('submitted_at')->label(__('Sent for review'))->since()->sortable()->toggleable(),
                TextColumn::make('updated_at')->label(__('Updated'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(CourseStatus::class),
                SelectFilter::make('owner_id')->label(__('Teacher'))->relationship('owner', 'name'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                static::publishAction(),
                static::rejectAction(),
                Action::make('preview')->label(__('View page'))->icon(Heroicon::OutlinedEye)->color('gray')
                    ->url(fn (Course $r) => route('courses.show', $r->slug), shouldOpenInNewTab: true)
                    ->visible(fn (Course $r) => $r->isPublished()),
                EditAction::make(),
            ]);
    }

    public static function publishAction(): Action
    {
        return Action::make('publish')
            ->label(__('Publish'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->visible(fn (Course $r) => in_array($r->status, [CourseStatus::Review, CourseStatus::Draft, CourseStatus::Archived], true) && auth()->user()->can('review', $r))
            ->action(function (Course $r) {
                $r->forceFill(['status' => CourseStatus::Published, 'published_at' => $r->published_at ?? now(), 'review_note' => null])->save();
                Notification::make()->success()->title(__('Course published'))->send();
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')
            ->label(__('Send back'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->visible(fn (Course $r) => $r->status === CourseStatus::Review && auth()->user()->can('review', $r))
            ->schema([Textarea::make('note')->label(__('What should the teacher change?'))->required()->maxLength(2000)])
            ->action(function (Course $r, array $data) {
                $r->forceFill(['status' => CourseStatus::Draft, 'review_note' => $data['note']])->save();
                Notification::make()->success()->title(__('Sent back to the teacher'))->send();
            });
    }

    public static function archiveAction(): Action
    {
        return Action::make('archive')
            ->label(__('Archive'))
            ->icon(Heroicon::OutlinedArchiveBox)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription(__('The course disappears from the catalog. Enrolled students keep access to what they started.'))
            ->visible(fn (Course $r) => $r->isPublished() && auth()->user()->can('review', $r))
            ->action(fn (Course $r) => $r->forceFill(['status' => CourseStatus::Archived])->save());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCourses::route('/'),
            'edit' => EditCourse::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
