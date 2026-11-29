<?php

namespace App\Filament\Exports;

use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

/** CSV/XLSX exports run in the queue (cron worker); the file appears in the bell notifications. */
abstract class BaseExporter extends Exporter
{
    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = trans_choice(':count row exported.|:count rows exported.', $export->successful_rows, ['count' => $export->successful_rows]);

        if ($failed = $export->getFailedRowsCount()) {
            $body .= ' '.trans_choice(':count row failed.|:count rows failed.', $failed, ['count' => $failed]);
        }

        return $body;
    }

    protected static function canSeePayments(): bool
    {
        return auth()->user()?->can('payments.view') ?? false;
    }
}
