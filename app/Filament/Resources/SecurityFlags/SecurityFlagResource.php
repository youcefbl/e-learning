<?php

namespace App\Filament\Resources\SecurityFlags;

use App\Filament\NavGroup;
use App\Filament\Resources\SecurityFlags\Pages\ListSecurityFlags;
use App\Filament\Resources\Users\UserResource;
use App\Models\SecurityFlag;
use App\Models\User;
use App\Services\Security\Evidence;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * "Accounts to check" (security plan S3): accounts a rule found unusual. The office looks at
 * the sign-ins and the access log on the user's page, then closes the flag.
 */
class SecurityFlagResource extends Resource
{
    protected static ?string $model = SecurityFlag::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::People;

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'accounts-to-check';

    public static function getModelLabel(): string
    {
        return __('Account to check');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Accounts to check');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('security.review') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = SecurityFlag::query()->open()->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    /** "Opened 14 videos (5 h 20 min) in one hour" and so on, from the rule's details. */
    public static function describe(SecurityFlag $flag): string
    {
        $d = $flag->details ?? [];

        return match ($flag->rule) {
            SecurityFlag::LIMIT_REACHED => ($d['limit'] ?? '') === 'files'
                ? __('Reached the limit of :max files a day', ['max' => $d['max'] ?? '?'])
                : __('Reached the limit of :max different :what an hour', ['max' => $d['max'] ?? '?', 'what' => ($d['limit'] ?? '') === 'videos' ? __('videos') : __('lessons')]),
            SecurityFlag::FAST_VIEWING => __(':n videos (:minutes min of video) opened in one hour', ['n' => $d['videos'] ?? '?', 'minutes' => $d['minutes'] ?? '?']),
            SecurityFlag::MANY_NETWORKS => __('Used from :n different networks in one day', ['n' => $d['networks'] ?? '?']),
            SecurityFlag::DEVICE_LIMIT => __('Tried to sign in on new devices past the limit :n times this week', ['n' => $d['attempts'] ?? '?']),
            default => $flag->rule,
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'reviewer']))
            ->columns([
                TextColumn::make('updated_at')->label(__('Date'))->since()->sortable(),
                TextColumn::make('user.name')->label(__('Student'))->searchable()
                    ->description(fn (SecurityFlag $r) => $r->user?->email)
                    ->url(fn (SecurityFlag $r) => $r->user && UserResource::canEdit($r->user) ? UserResource::getUrl('edit', ['record' => $r->user]) : null),
                TextColumn::make('rule')->label(__('What was noticed'))->state(fn (SecurityFlag $r) => static::describe($r))->wrap()
                    ->description(fn (SecurityFlag $r) => ($r->details['times'] ?? 1) > 1 ? __(':n times', ['n' => $r->details['times']]) : null),
                TextColumn::make('user.content_frozen_at')->label(__('Lessons'))->badge()
                    ->state(fn (SecurityFlag $r) => $r->user?->content_frozen_at ? __('Paused') : __('Open'))
                    ->color(fn (SecurityFlag $r) => $r->user?->content_frozen_at ? 'danger' : 'gray'),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn ($state) => __("flag_status.{$state}"))
                    ->color(fn ($state) => ['open' => 'warning', 'resolved' => 'success', 'dismissed' => 'gray'][$state] ?? 'gray')
                    ->description(fn (SecurityFlag $r) => $r->reviewer ? $r->reviewer->name.($r->note ? ' — '.$r->note : '') : null),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))
                    ->options(collect([SecurityFlag::OPEN, SecurityFlag::RESOLVED, SecurityFlag::DISMISSED])->mapWithKeys(fn ($s) => [$s => __("flag_status.{$s}")]))
                    ->default(SecurityFlag::OPEN),
                SelectFilter::make('rule')->label(__('What was noticed'))->options([
                    SecurityFlag::LIMIT_REACHED => __('flag_rule.limit_reached'),
                    SecurityFlag::FAST_VIEWING => __('flag_rule.fast_viewing'),
                    SecurityFlag::MANY_NETWORKS => __('flag_rule.many_networks'),
                    SecurityFlag::DEVICE_LIMIT => __('flag_rule.device_limit'),
                ]),
            ])
            ->recordActions([
                // Sign-ins and opened content of the account, as a CSV (security plan S5).
                Action::make('evidence')->label(__('Export'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->visible(fn (SecurityFlag $r) => $r->user !== null)
                    ->action(fn (SecurityFlag $r) => app(Evidence::class)->download($r->user)),
                Action::make('review')->label(__('Close'))->icon('heroicon-o-check')
                    ->visible(fn (SecurityFlag $r) => $r->status === SecurityFlag::OPEN)
                    ->schema([
                        Toggle::make('shared')->label(__('The account is being shared or misused'))
                            ->helperText(__('Off: nothing wrong (for example a student studying a lot before an exam).')),
                        Toggle::make('pause')->label(__('Pause access to lessons'))
                            ->default(fn (SecurityFlag $r) => (bool) $r->user?->content_frozen_at),
                        Textarea::make('note')->label(__('Note'))->rows(2)->maxLength(500),
                    ])
                    ->action(function (SecurityFlag $record, array $data) {
                        $record->forceFill([
                            'status' => $data['shared'] ? SecurityFlag::RESOLVED : SecurityFlag::DISMISSED,
                            'reviewed_by' => auth()->id(),
                            'reviewed_at' => now(),
                            'note' => $data['note'] ?? null,
                        ])->save();
                        if ($record->user) {
                            static::setPaused($record->user, (bool) $data['pause']);
                        }
                    }),
            ]);
    }

    public static function setPaused(User $user, bool $paused): void
    {
        if ($paused === (bool) $user->content_frozen_at) {
            return;
        }
        $user->forceFill(['content_frozen_at' => $paused ? now() : null])->saveQuietly();
        activity('security')->causedBy(auth()->user())->performedOn($user)
            ->event($paused ? 'content_paused' : 'content_resumed')->log($paused ? 'security.content_paused' : 'security.content_resumed');
    }

    public static function getPages(): array
    {
        return ['index' => ListSecurityFlags::route('/')];
    }
}
