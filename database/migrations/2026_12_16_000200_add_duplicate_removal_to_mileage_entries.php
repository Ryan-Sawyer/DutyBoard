<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An administrator can remove a run that was logged twice. The row
        // stays, so its id, unit, date, and who entered it are still on
        // record, but its run values are cleared to null and it records who
        // removed it, when, and why (decision 0012).
        Schema::table('mileage_entries', function (Blueprint $table) {
            $table->string('run_number', 30)->nullable()->change();
            $table->unsignedInteger('start_odometer')->nullable()->change();
            $table->unsignedInteger('end_odometer')->nullable()->change();

            // Set together when a duplicate is removed. Null otherwise.
            $table->timestamp('removed_at')->nullable();
            $table->foreignId('removed_by_id')->nullable()->constrained('users');
            $table->string('removal_reason', 1000)->nullable();

            $table->index('removed_at');
        });

        // The correction row that keeps the values a removal cleared, so the
        // run's history still shows what was entered (decision 0011).
        Schema::table('mileage_corrections', function (Blueprint $table) {
            $table->boolean('removes_duplicate')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('mileage_corrections', function (Blueprint $table) {
            $table->dropColumn('removes_duplicate');
        });

        // Going back only works while no duplicates have been removed, because
        // removed runs have no readings.
        Schema::table('mileage_entries', function (Blueprint $table) {
            $table->dropIndex(['removed_at']);
            $table->dropConstrainedForeignId('removed_by_id');
            $table->dropColumn(['removed_at', 'removal_reason']);

            $table->string('run_number', 30)->nullable(false)->change();
            $table->unsignedInteger('start_odometer')->nullable(false)->change();
            $table->unsignedInteger('end_odometer')->nullable(false)->change();
        });
    }
};
