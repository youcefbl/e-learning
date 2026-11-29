<?php

namespace App\Filament\Resources\ClassGroups\RelationManagers;

use App\Filament\Exports\EnrollmentExporter;
use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ExportAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Students in the group. Adding one enrolls them in the course (staff enrollment: no subscription needed). */
class EnrollmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'enrollments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Students');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->columns([
                TextColumn::make('user.name')->label(__('Student'))->searchable()->description(fn (Enrollment $r) => $r->user->email),
                TextColumn::make('progress_percent')->label(__('Progress'))->suffix('%')->sortable(),
                TextColumn::make('last_activity_at')->label(__('Last activity'))->since()->placeholder('—'),
                TextColumn::make('source')->label(__('Access'))->formatStateUsing(fn ($state) => __("enrollment_source.{$state}"))->badge()->color('gray')
                    ->description(fn (Enrollment $r) => $r->source === Enrollment::SOURCE_STAFF ? $r->grant_reason : null),
            ])
            ->headerActions([
                ExportAction::make()->exporter(EnrollmentExporter::class)->label(__('Export'))->color('gray')
                    ->modifyQueryUsing(fn ($query) => $query->where('class_group_id', $this->getOwnerRecord()->getKey())),
                Action::make('add')->label(__('Add students'))->icon('heroicon-o-user-plus')
                    ->authorize(fn () => auth()->user()->can('enrollments.manage'))
                    ->schema([
                        Select::make('users')->label(__('Students'))->multiple()->required()->searchable()
                            ->getSearchResultsUsing(fn (string $search) => User::query()->role(User::ROLE_STUDENT)
                                ->where(fn ($q) => $q->where('name', 'ilike', "%{$search}%")->orWhere('email', 'ilike', "%{$search}%")->orWhere('phone', 'ilike', "%{$search}%"))
                                ->limit(20)->get()->mapWithKeys(fn (User $u) => [$u->id => "{$u->name} ({$u->email})"])->all())
                            ->getOptionLabelsUsing(fn (array $values) => User::query()->whereKey($values)->pluck('name', 'id')->all()),
                        Select::make('source')->label(__('Access'))->options([
                            Enrollment::SOURCE_STAFF => __('enrollment_source.staff'),
                            Enrollment::SOURCE_SUBSCRIPTION => __('enrollment_source.subscription'),
                        ])->default(Enrollment::SOURCE_SUBSCRIPTION)->required()->live()
                            ->helperText(__('"Subscription": the student needs a current subscription. "Granted by the school": access without one.')),
                        // Free access is reported each month by who gave it (security plan S4).
                        TextInput::make('grant_reason')->label(__('Why the school grants access'))
                            ->placeholder(__('For example: scholarship, staff child, paid in another way'))
                            ->visible(fn ($get) => $get('source') === Enrollment::SOURCE_STAFF)
                            ->requiredIf('source', Enrollment::SOURCE_STAFF)->maxLength(255),
                    ])
                    ->action(function (array $data) {
                        /** @var ClassGroup $group */
                        $group = $this->getOwnerRecord();
                        $count = $group->enrollments()->count();
                        foreach ($data['users'] as $userId) {
                            Enrollment::query()->updateOrCreate(
                                ['user_id' => $userId, 'course_id' => $group->course_id],
                                ['class_group_id' => $group->id, 'status' => 'active', 'source' => $data['source'], 'enrolled_by' => auth()->id(),
                                    'grant_reason' => $data['source'] === Enrollment::SOURCE_STAFF ? ($data['grant_reason'] ?? null) : null],
                            );
                        }
                        $after = $group->enrollments()->count();
                        $notification = Notification::make()->success()->title(trans_choice(':count student added|:count students added', $after - $count, ['count' => $after - $count]));
                        if ($group->capacity && $after > $group->capacity) {
                            $notification->warning()->body(__('The group now has :n students for :c places.', ['n' => $after, 'c' => $group->capacity]));
                        }
                        $notification->send();
                    }),
            ])
            ->recordActions([
                DeleteAction::make()->label(__('Remove'))->modalHeading(__('Remove from the group and the course?')),
            ]);
    }
}
