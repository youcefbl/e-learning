<?php

namespace App\Filament;

use Filament\Support\Contracts\HasLabel;

/** Sidebar groups, in display order. */
enum NavGroup implements HasLabel
{
    case Learning;
    case People;
    case Payments;
    case Live;
    case Support;
    case Reports;
    case Administration;

    public function getLabel(): string
    {
        return __($this->name);
    }
}
