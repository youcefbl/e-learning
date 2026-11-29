<?php

namespace App\Filament\Widgets;

use App\Enums\CourseStatus;
use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\LiveClasses\LiveClassResource;
use App\Filament\Resources\SecurityFlags\SecurityFlagResource;
use App\Models\Conversation;
use App\Models\Course;
use App\Models\LiveClass;
use App\Models\SecurityFlag;
use App\Models\SubscriptionRequest;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * The office's to-do list, first on the dashboard: each tile opens its filtered worklist.
 * Only the tiles a person can act on are shown.
 */
class NeedsAttention extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = null;

    public function getHeading(): ?string
    {
        return __('Needs attention');
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        $tile = fn (string $label, int $n, string $todo, string $url) => Stat::make($label, $n)
            ->description($n ? $todo : __('All clear'))
            ->color($n ? 'warning' : 'gray')
            ->url($url);
        $stats = [];

        if ($user->can('payments.record')) {
            $stats[] = $tile(__('Payment requests'), SubscriptionRequest::query()->where('status', 'open')->count(),
                __('Students waiting to pay'), route('filament.admin.resources.subscription-requests.index'));
        }
        if ($user->can('courses.review') && CourseResource::canViewAny()) {
            $stats[] = $tile(__('Courses to review'), Course::query()->where('status', CourseStatus::Review)->count(),
                __('Submitted by teachers'), CourseResource::getUrl('index', ['filters' => ['status' => ['value' => CourseStatus::Review->value]]]));
        }
        if (LiveClassResource::canViewAny()) {
            $failed = LiveClass::query()->where('status', LiveClass::FAILED)->where('starts_at', '>', now()->subHour())->count();
            $stats[] = $tile(__('Classes without a link'), $failed,
                __('The meeting could not be created'), LiveClassResource::getUrl('index', ['filters' => ['status' => ['value' => LiveClass::FAILED], 'upcoming' => ['isActive' => false]]]));
        }
        if ($user->can('security.review')) {
            $stats[] = $tile(__('Accounts to check'), SecurityFlag::query()->open()->count(),
                __('Possible account sharing or copying'), SecurityFlagResource::getUrl('index'));
        }
        if ($user->can('support.reply')) {
            // Open threads whose last message is the student's: waiting for an answer.
            $waiting = Conversation::query()->where('type', Conversation::SUPPORT)->where('status', 'open')
                ->whereHas('lastMessage', fn ($q) => $q->whereColumn('messages.user_id', 'conversations.student_id'))->count();
            $stats[] = $tile(__('Unanswered support'), $waiting, __('Students waiting for a reply'), url('/app/messages?tab=support'));
        }

        return $stats;
    }
}
