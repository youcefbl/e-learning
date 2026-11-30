<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The day the student paid (business date), which can be before the day the office recorded it.
 * Existing payments take the day they were recorded, in the school's time zone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->date('paid_on')->nullable()->after('amount');
        });
        DB::update("update payments set paid_on = (created_at at time zone 'UTC' at time zone ?)::date", [config('taalim.default_timezone')]);
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('paid_on'));
    }
};
