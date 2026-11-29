@php($money = fn ($n) => number_format($n, 0, ',', ' ').' DA')
<x-filament-panels::page>
    <x-filament::section>
        {{ $this->form }}
    </x-filament::section>

    @can('payments.view')
        <div class="grid gap-6 lg:grid-cols-2">
            @foreach ([[__('Payments by method'), $this->paymentsByMethod()], [__('Payments by plan'), $this->paymentsByPlan()]] as [$title, $rows])
                <x-filament::section :heading="$title">
                    @if (empty($rows))
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('No payments in this period.') }}</p>
                    @else
                        <table class="w-full text-sm">
                            <thead><tr class="text-start text-gray-500 dark:text-gray-400"><th class="py-2 text-start font-medium"></th><th class="py-2 text-end font-medium">{{ __('Payments') }}</th><th class="py-2 text-end font-medium">{{ __('Total') }}</th></tr></thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                @foreach ($rows as $r)
                                    <tr><td class="py-2">{{ $r['label'] }}</td><td class="py-2 text-end tabular-nums">{{ $r['payments'] }}</td><td class="py-2 text-end font-medium tabular-nums">{{ $money($r['total']) }}</td></tr>
                                @endforeach
                                <tr class="font-semibold"><td class="py-2">{{ __('Total') }}</td><td class="py-2 text-end tabular-nums">{{ array_sum(array_column($rows, 'payments')) }}</td><td class="py-2 text-end tabular-nums">{{ $money(array_sum(array_column($rows, 'total'))) }}</td></tr>
                            </tbody>
                        </table>
                    @endif
                </x-filament::section>
            @endforeach
        </div>
    @endcan

    @can('payments.view')
        <x-filament::section :heading="__('Cash by staff member')" :description="__('For the evening count: cash to hand in is the cash a person recorded minus the cash payments they refunded.')">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[40rem] text-sm">
                    <thead><tr class="text-gray-500 dark:text-gray-400"><th class="py-2 text-start font-medium">{{ __('Staff member') }}</th><th class="py-2 text-end font-medium">{{ __('Payments') }}</th><th class="py-2 text-end font-medium">{{ __('Cash') }}</th><th class="py-2 text-end font-medium">{{ __('Transfer and other') }}</th><th class="py-2 text-end font-medium">{{ __('Refunds') }}</th><th class="py-2 text-end font-medium">{{ __('Cash to hand in') }}</th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @forelse ($this->cashByStaff() as $r)
                            <tr><td class="py-2">{{ $r['label'] }}</td><td class="py-2 text-end tabular-nums">{{ $r['payments'] }}</td><td class="py-2 text-end tabular-nums">{{ $money($r['cash']) }}</td><td class="py-2 text-end tabular-nums">{{ $money($r['other']) }}</td><td class="py-2 text-end tabular-nums">{{ $r['refunds'] ? $r['refunds'].' · '.$money($r['refunded']) : '—' }}</td><td class="py-2 text-end font-semibold tabular-nums">{{ $money($r['hand_in']) }}</td></tr>
                        @empty
                            <tr><td colspan="6" class="py-4 text-gray-500 dark:text-gray-400">{{ __('No payments in this period.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endcan

    @can('enrollments.manage')
        <x-filament::section :heading="__('Access granted by the school')" :description="__('Students given access without a subscription in this period, by whom and why.')">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[40rem] text-sm">
                    <thead><tr class="text-gray-500 dark:text-gray-400"><th class="py-2 text-start font-medium">{{ __('Date') }}</th><th class="py-2 text-start font-medium">{{ __('Student') }}</th><th class="py-2 text-start font-medium">{{ __('Course') }}</th><th class="py-2 text-start font-medium">{{ __('Granted by') }}</th><th class="py-2 text-start font-medium">{{ __('Reason') }}</th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @forelse ($this->grants() as $r)
                            <tr><td class="py-2 whitespace-nowrap">{{ $r['date'] }}</td><td class="py-2"><bdi>{{ $r['student'] }}</bdi></td><td class="py-2"><bdi>{{ $r['course'] }}</bdi></td><td class="py-2">{{ $r['by'] }}</td><td class="py-2"><bdi>{{ $r['reason'] }}</bdi></td></tr>
                        @empty
                            <tr><td colspan="5" class="py-4 text-gray-500 dark:text-gray-400">{{ __('No free access given in this period.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endcan

    <x-filament::section :heading="__('Courses')">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[36rem] text-sm">
                <thead><tr class="text-gray-500 dark:text-gray-400"><th class="py-2 text-start font-medium">{{ __('Course') }}</th><th class="py-2 text-end font-medium">{{ __('Enrolled') }}</th><th class="py-2 text-end font-medium">{{ __('Active in period') }}</th><th class="py-2 text-end font-medium">{{ __('Average progress %') }}</th><th class="py-2 text-end font-medium">{{ __('Completed') }}</th></tr></thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    @forelse ($this->courses() as $r)
                        <tr><td class="py-2">{{ $r['label'] }}</td><td class="py-2 text-end tabular-nums">{{ $r['enrolled'] }}</td><td class="py-2 text-end tabular-nums">{{ $r['active'] }}</td><td class="py-2 text-end tabular-nums">{{ $r['avg_progress'] }}%</td><td class="py-2 text-end tabular-nums">{{ $r['completed'] }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="py-4 text-gray-500 dark:text-gray-400">{{ __('No published course yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section :heading="__('Live class attendance')" :description="__('Students who joined (app click or meeting report) out of the group size, per class.')">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[36rem] text-sm">
                <thead><tr class="text-gray-500 dark:text-gray-400"><th class="py-2 text-start font-medium">{{ __('Group') }}</th><th class="py-2 text-start font-medium">{{ __('Teacher') }}</th><th class="py-2 text-end font-medium">{{ __('Classes') }}</th><th class="py-2 text-end font-medium">{{ __('Students') }}</th><th class="py-2 text-end font-medium">{{ __('Attendance %') }}</th></tr></thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    @forelse ($this->attendance() as $r)
                        <tr><td class="py-2">{{ $r['label'] }}</td><td class="py-2">{{ $r['teacher'] }}</td><td class="py-2 text-end tabular-nums">{{ $r['classes'] }}</td><td class="py-2 text-end tabular-nums">{{ $r['students'] }}</td><td class="py-2 text-end font-medium tabular-nums">{{ $r['rate'] }}%</td></tr>
                    @empty
                        <tr><td colspan="5" class="py-4 text-gray-500 dark:text-gray-400">{{ __('No live class in this period.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
