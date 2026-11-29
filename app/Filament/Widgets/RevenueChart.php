<?php

namespace App\Filament\Widgets;

use App\Models\Payment;
use Filament\Widgets\ChartWidget;

class RevenueChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        return auth()->user()?->can('payments.view') ?? false;
    }

    public function getHeading(): string
    {
        return __('Payments per month (DA)');
    }

    protected function getData(): array
    {
        $tz = config('taalim.default_timezone');
        $start = now($tz)->subMonths(11)->startOfMonth();
        $rows = Payment::query()->whereNull('refunded_at')->where('created_at', '>=', $start->copy()->utc())
            ->selectRaw("to_char(created_at AT TIME ZONE 'UTC' AT TIME ZONE ?, 'YYYY-MM') as m, sum(amount) as total, count(*) as n", [$tz])
            ->groupBy('m')->pluck('total', 'm');

        $labels = [];
        $values = [];
        for ($d = $start->copy(); $d <= now($tz); $d->addMonth()) {
            $labels[] = $d->locale(app()->getLocale())->isoFormat('MMM YY');
            $values[] = (int) ($rows[$d->format('Y-m')] ?? 0);
        }

        return [
            'datasets' => [['label' => __('Payments'), 'data' => $values, 'backgroundColor' => '#0d6e6e', 'borderRadius' => 4]],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
