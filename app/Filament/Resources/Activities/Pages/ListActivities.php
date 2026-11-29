<?php

namespace App\Filament\Resources\Activities\Pages;

use App\Filament\Resources\Activities\ActivityResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListActivities extends ListRecords
{
    protected static string $resource = ActivityResource::class;

    /**
     * "Security": sign-ins, sign-outs from elsewhere, device limits, flags, paused lessons, role
     * and permission changes, refunds and settings (security plan S4).
     */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('All')),
            'security' => Tab::make(__('Security'))->modifyQueryUsing(fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('log_name', 'security')
                ->orWhereIn('description', ['payment.refunded', 'settings.updated']))),
        ];
    }
}
