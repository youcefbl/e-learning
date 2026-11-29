<?php

namespace App\Filament\Widgets;

use App\Models\LiveClass;
use App\Models\Payment;
use App\Models\Subscription;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Figures for the school (the to-do counts are in NeedsAttention). */
class KpiOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '120s';

    protected function getStats(): array
    {
        $tz = config('taalim.default_timezone');
        $monthStart = now($tz)->startOfMonth()->utc();
        $lastMonthStart = now($tz)->subMonthNoOverflow()->startOfMonth()->utc();
        $revenue = fn ($from, $to) => (int) Payment::query()->whereNull('refunded_at')->whereBetween('created_at', [$from, $to])->sum('amount');
        $thisMonth = $revenue($monthStart, now());
        $lastMonthSameDay = $revenue($lastMonthStart, now()->subMonthNoOverflow());
        $money = fn (int $n) => number_format($n, 0, ',', ' ').' DA';

        $stats = [
            Stat::make(__('Active subscriptions'), Subscription::query()->current()->distinct('user_id')->count('user_id'))
                ->description(trans_choice(':count ends this week|:count end this week', $n = Subscription::query()->where('status', 'active')
                    ->whereBetween('paid_until', [today($tz)->toDateString(), today($tz)->addDays(7)->toDateString()])->count(), ['count' => $n]))
                ->color($n ? 'warning' : 'gray'),
            Stat::make(__('Upcoming live classes (7 days)'), LiveClass::query()->where('status', '!=', LiveClass::CANCELLED)->whereBetween('starts_at', [now(), now()->addDays(7)])->count())
                ->description(($f = LiveClass::query()->where('status', LiveClass::FAILED)->where('starts_at', '>', now())->count()) ? trans_choice(':count with a link problem|:count with a link problem', $f, ['count' => $f]) : __('All links ready'))
                ->color($f ? 'danger' : 'success'),
        ];

        if (auth()->user()?->can('payments.view')) {
            array_unshift($stats, Stat::make(__('Payments this month'), $money($thisMonth))
                ->description(__('Same day last month: :amount', ['amount' => $money($lastMonthSameDay)]))
                ->descriptionIcon($thisMonth >= $lastMonthSameDay ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
                ->color($thisMonth >= $lastMonthSameDay ? 'success' : 'warning'));
        }

        return $stats;
    }
}
