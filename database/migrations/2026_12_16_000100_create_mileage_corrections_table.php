<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A supervisor's correction to a run mileage entry (A8). The entry
        // itself holds the current values; each correction adds one row here
        // with what changed, from what, to what, who did it, when, and why.
        // Rows are never changed or deleted, so the first correction of an
        // entry always shows what the crew originally entered (decision 0011).
        Schema::create('mileage_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mileage_entry_id')->constrained();

            // The supervisor or administrator who made the correction.
            $table->foreignId('user_id')->constrained();

            // Why. Required. Like every free-text field, no patient
            // information (decision 0005).
            $table->string('reason', 1000);

            // What changed, as {"end_odometer": {"from": 48200, "to": 48250}}.
            // Fields: unit_id, run_date, run_number, start_odometer,
            // end_odometer, crew (a list of user ids), and warnings when the
            // correction changed them.
            $table->jsonb('field_changes');

            // When. Rows never change, so there's no updated_at.
            $table->timestamp('created_at');

            $table->index('mileage_entry_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mileage_corrections');
    }
};
