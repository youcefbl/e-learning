<?php

namespace App\Filament\Pages;

use App\Filament\NavGroup;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveAttendance;
use App\Models\LiveClass;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Payments by method and plan, course engagement and live class attendance,
 * for a date range, each downloadable as CSV.
 *
 * @property-read Schema $form
 */
class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Reports;

    protected string $view = 'filament.pages.reports';

    /** @var array{from: ?string, until: ?string} */
    public array $filters = ['from' => null, 'until' => null];

    public static function getNavigationLabel(): string
    {
        return __('Reports');
    }

    public function getTitle(): string
    {
        return __('Reports');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('reports.view') ?? false;
    }

    public function mount(): void
    {
        $tz = config('taalim.default_timezone');
        $this->filters = ['from' => now($tz)->startOfMonth()->toDateString(), 'until' => now($tz)->toDateString()];
        $this->form->fill($this->filters);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(2)->components([
            DatePicker::make('from')->label(__('From'))->required()->live(),
            DatePicker::make('until')->label(__('Until'))->required()->afterOrEqual('from')->live(),
        ]);
    }

    /** @return array{0: Carbon, 1: Carbon} UTC bounds of the selected days in the school's time zone */
    protected function range(): array
    {
        $tz = config('taalim.default_timezone');

        return [
            Carbon::parse($this->filters['from'] ?? 'today', $tz)->startOfDay()->utc(),
            Carbon::parse($this->filters['until'] ?? 'today', $tz)->endOfDay()->utc(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function paymentsByMethod(): array
    {
        if (! auth()->user()->can('payments.view')) {
            return [];
        }
        [$from, $to] = $this->range();

        return Payment::query()->whereNull('refunded_at')->whereBetween('created_at', [$from, $to])
            ->selectRaw('method, count(*) as payments, sum(amount) as total')->groupBy('method')->orderByDesc('total')->get()
            ->map(fn ($r) => ['label' => __("payment_method.{$r->method}"), 'payments' => (int) $r->payments, 'total' => (int) $r->total])->all();
    }

    /** @return list<array<string, mixed>> */
    public function paymentsByPlan(): array
    {
        if (! auth()->user()->can('payments.view')) {
            return [];
        }
        [$from, $to] = $this->range();

        return Payment::query()->whereNull('payments.refunded_at')->whereBetween('payments.created_at', [$from, $to])
            ->join('subscriptions', 'subscriptions.id', '=', 'payments.subscription_id')
            ->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->selectRaw('plans.id, plans.name, count(*) as payments, sum(payments.amount) as total')
            ->groupBy('plans.id', 'plans.name')->orderByDesc('total')->get()
            ->map(fn ($r) => ['label' => (new Plan(['name' => json_decode($r->name, true)]))->translate('name'), 'payments' => (int) $r->payments, 'total' => (int) $r->total])->all();
    }

    /**
     * Cash by staff member (security plan S4): for the evening count, what each person recorded
     * and refunded. "Cash to hand in" = cash recorded minus cash refunded by that person.
     *
     * @return list<array<string, mixed>>
     */
    public function cashByStaff(): array
    {
        if (! auth()->user()->can('payments.view')) {
            return [];
        }
        [$from, $to] = $this->range();

        $recorded = Payment::query()->whereBetween('created_at', [$from, $to])->whereNotNull('recorded_by')
            ->selectRaw("recorded_by as staff_id, count(*) as payments, sum(case when method = 'cash' then amount else 0 end) as cash, sum(case when method <> 'cash' then amount else 0 end) as other")
            ->groupBy('recorded_by')->get()->keyBy('staff_id');
        $refunded = Payment::query()->whereBetween('refunded_at', [$from, $to])->whereNotNull('refunded_by')
            ->selectRaw("refunded_by as staff_id, count(*) as refunds, sum(case when method = 'cash' then amount else 0 end) as cash_refunded, sum(amount) as refunded")
            ->groupBy('refunded_by')->get()->keyBy('staff_id');
        $names = User::query()->withTrashed()->whereKey($recorded->keys()->merge($refunded->keys())->unique())->pluck('name', 'id');

        return $names->map(fn ($name, $id) => [
            'label' => $name,
            'payments' => (int) ($recorded[$id]->payments ?? 0),
            'cash' => (int) ($recorded[$id]->cash ?? 0),
            'other' => (int) ($recorded[$id]->other ?? 0),
            'refunds' => (int) ($refunded[$id]->refunds ?? 0),
            'refunded' => (int) ($refunded[$id]->refunded ?? 0),
            'hand_in' => (int) ($recorded[$id]->cash ?? 0) - (int) ($refunded[$id]->cash_refunded ?? 0),
        ])->sortByDesc('cash')->values()->all();
    }

    /**
     * Access "granted by the school" in the period (security plan S4), with who gave it and why.
     *
     * @return list<array<string, mixed>>
     */
    public function grants(): array
    {
        if (! auth()->user()->can('enrollments.manage')) {
            return [];
        }
        [$from, $to] = $this->range();

        return Enrollment::query()->where('source', Enrollment::SOURCE_STAFF)->whereBetween('created_at', [$from, $to])
            ->with(['user:id,name', 'course:id,title', 'enrolledBy:id,name'])->latest()->limit(200)->get()
            ->map(fn (Enrollment $e) => [
                'date' => $e->created_at->setTimezone(config('taalim.default_timezone'))->isoFormat('ll'),
                'student' => $e->user?->name,
                'course' => $e->course?->translate('title'),
                'by' => $e->enrolledBy?->name ?? '—',
                'reason' => $e->grant_reason ?? '—',
            ])->all();
    }

    /** @return list<array<string, mixed>> */
    public function courses(): array
    {
        [$from, $to] = $this->range();

        return Course::query()->published()->withCount([
            'enrollments as enrolled' => fn ($q) => $q->where('status', '!=', 'cancelled'),
            'enrollments as completed' => fn ($q) => $q->whereNotNull('completed_at'),
            'enrollments as active' => fn ($q) => $q->whereBetween('last_activity_at', [$from, $to]),
        ])->withAvg(['enrollments as avg_progress' => fn ($q) => $q->where('status', '!=', 'cancelled')], 'progress_percent')
            ->orderByDesc('enrolled')->get()
            ->map(fn (Course $c) => [
                'label' => $c->translate('title'),
                'enrolled' => $c->enrolled,
                'active' => $c->active,
                'avg_progress' => (int) round((float) $c->avg_progress),
                'completed' => $c->completed,
            ])->all();
    }

    /** @return list<array<string, mixed>> */
    public function attendance(): array
    {
        [$from, $to] = $this->range();
        $classes = LiveClass::query()->where('status', LiveClass::SCHEDULED)->whereBetween('starts_at', [$from, min($to, now())])
            ->with(['group' => fn ($q) => $q->withCount(['enrollments' => fn ($e) => $e->where('status', '!=', 'cancelled')]), 'teacher'])->get();

        return $classes->groupBy('class_group_id')->map(function ($rows) {
            $group = $rows->first()->group;
            $present = LiveAttendance::query()->whereIn('live_class_id', $rows->pluck('id'))->whereNotNull('user_id')->distinct()->count(\DB::raw("live_class_id || '-' || user_id"));
            $possible = $rows->count() * max(1, $group->enrollments_count);

            return [
                'label' => $group->name,
                'teacher' => $rows->first()->teacher?->name,
                'classes' => $rows->count(),
                'students' => $group->enrollments_count,
                'rate' => (int) round($present * 100 / $possible),
            ];
        })->sortByDesc('classes')->values()->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csvPayments')->label(__('Payments CSV'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->visible(fn () => auth()->user()->can('payments.view'))
                ->action(fn () => $this->csv('payments', [__('Date'), __('Student'), __('Plan'), __('Amount'), __('Method'), __('Reference'), __('Recorded by')],
                    Payment::query()->whereNull('refunded_at')->whereBetween('created_at', $this->range())->with(['user', 'subscription.plan', 'recorder'])->orderBy('created_at')->lazy()
                        ->map(fn (Payment $p) => [$p->created_at->setTimezone(config('taalim.default_timezone'))->format('Y-m-d H:i'), $p->user->name, $p->subscription->plan->translate('name'), $p->amount, __("payment_method.{$p->method}"), $p->reference, $p->recorder?->name]))),
            Action::make('csvCourses')->label(__('Courses CSV'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(fn () => $this->csv('courses', [__('Course'), __('Enrolled'), __('Active in period'), __('Average progress %'), __('Completed')], collect($this->courses())->map(fn ($r) => array_values($r)))),
            Action::make('csvAttendance')->label(__('Attendance CSV'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(fn () => $this->csv('attendance', [__('Group'), __('Teacher'), __('Classes'), __('Students'), __('Attendance %')], collect($this->attendance())->map(fn ($r) => array_values($r)))),
        ];
    }

    /** UTF-8 with BOM so Excel shows Arabic correctly. */
    protected function csv(string $name, array $header, iterable $rows): StreamedResponse
    {
        $file = sprintf('%s-%s-%s.csv', $name, $this->filters['from'], $this->filters['until']);

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
