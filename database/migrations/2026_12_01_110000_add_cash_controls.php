<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Security plan S4, front-desk cash: who refunded a payment, a secret code for the receipt's
 * check page, and a reason for access "granted by the school". Refunding gets its own
 * permission (admins only by default), apart from recording payments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            // Secret part of the receipt's check page link (/receipts/{code}).
            $table->string('receipt_code', 16)->nullable()->unique();
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->string('grant_reason', 255)->nullable();
        });

        foreach (DB::table('payments')->whereNull('receipt_code')->pluck('id') as $id) {
            DB::table('payments')->where('id', $id)->update(['receipt_code' => Str::lower(Str::random(12))]);
        }

        Permission::findOrCreate('payments.refund', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('enrollments', fn (Blueprint $table) => $table->dropColumn('grant_reason'));
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refunded_by');
            $table->dropColumn('receipt_code');
        });
    }
};
