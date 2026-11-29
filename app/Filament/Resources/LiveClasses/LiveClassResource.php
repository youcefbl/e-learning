<?php

namespace App\Filament\Resources\LiveClasses;

use App\Filament\NavGroup;
use App\Filament\Resources\LiveClasses\Pages\ListLiveClasses;
use App\Models\LiveClass;
use App\Services\Live\LiveClasses;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Overview of all live classes (teachers schedule them in the app). */
class LiveClassResource extends Resource
{
    protected static ?string $model = LiveClass::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Live;

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('Live class');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Live classes');
    }

    public static function canViewAny(): bool
    {
        return (bool) (auth()->user()?->can('live.manage_accounts') || auth()->user()?->can('groups.manage'));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = LiveClass::query()->where('status', LiveClass::FAILED)->where('starts_at', '>', now())->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        $tz = config('taalim.default_timezone');

        return $table
            ->defaultSort('starts_at')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['course', 'group', 'teacher', 'account'])->withCount('attendance'))
            ->columns([
                TextColumn::make('starts_at')->label(__('Starts'))->dateTime(timezone: $tz)->sortable(),
                TextColumn::make('title')->label(__('Title'))->searchable()->description(fn (LiveClass $r) => $r->group->name),
                TextColumn::make('teacher.name')->label(__('Teacher')),
                TextColumn::make('provider')->label(__('Service'))->badge()->color('gray')->formatStateUsing(fn ($state) => ['zoom' => 'Zoom', 'google' => 'Meet', 'fake' => __('Test')][$state] ?? $state),
                TextColumn::make('state')->label(__('Status'))->badge()->state(fn (LiveClass $r) => $r->state())
                    ->formatStateUsing(fn ($state) => __("live_state.{$state}"))
                    ->color(fn ($state) => ['failed' => 'danger', 'cancelled' => 'gray', 'live' => 'success', 'open' => 'success', 'pending_link' => 'warning'][$state] ?? 'info')
                    ->description(fn (LiveClass $r) => $r->status === LiveClass::FAILED ? str($r->last_error)->limit(60) : null),
                TextColumn::make('attendance_count')->label(__('Attendance'))->numeric()->toggleable(),
            ])
            ->filters([
                Filter::make('upcoming')->label(__('Upcoming'))->default()->query(fn (Builder $query) => $query->upcoming()),
                SelectFilter::make('status')->label(__('Status'))->options(collect(['pending_link', 'scheduled', 'cancelled', 'failed'])->mapWithKeys(fn ($s) => [$s => __("live_status.{$s}")])),
                SelectFilter::make('teacher_id')->label(__('Teacher'))->relationship('teacher', 'name'),
            ])
            ->recordActions([
                Action::make('cancel')->label(__('Cancel'))->color('danger')->icon(Heroicon::OutlinedXCircle)
                    ->visible(fn (LiveClass $record) => ! in_array($record->state(), ['ended', 'cancelled'], true))
                    ->schema([Textarea::make('reason')->label(__('Reason (sent to students)'))->maxLength(500)])
                    ->requiresConfirmation()
                    ->action(fn (LiveClass $record, array $data) => app(LiveClasses::class)->cancel($record, $data['reason'] ?? null)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListLiveClasses::route('/')];
    }
}
