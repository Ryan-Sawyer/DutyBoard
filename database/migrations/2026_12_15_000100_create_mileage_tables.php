<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One run mileage entry: a unit's start and end odometer for one run (A7).
        // There are no patient or location fields, on purpose (decision 0005).
        Schema::create('mileage_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();

            // Who entered it. Filled in from the signed-in account.
            $table->foreignId('user_id')->constrained();

            $table->date('run_date');
            $table->string('run_number', 30);

            // Whole miles, as read off the dashboard. Miles driven are
            // end minus start, worked out when they're shown or totalled.
            $table->unsignedInteger('start_odometer');
            $table->unsignedInteger('end_odometer');

            // The unit's end reading from its previous entry, as it was when
            // this one was saved. Null for a unit's first entry.
            $table->unsignedInteger('previous_end_odometer')->nullable();

            // Odometer warnings the crew member saw and confirmed when saving,
            // such as ["end_below_start"]. Null when there were none.
            $table->jsonb('warnings')->nullable();

            $table->timestamp('entered_at');
            $table->timestamps();

            $table->index(['unit_id', 'run_date']);
            $table->index('run_date');
        });

        // The crew on the run. Anyone with an account, entered by whoever
        // logs the entry.
        Schema::create('mileage_entry_crew', function (Blueprint $table) {
            $table->foreignId('mileage_entry_id')->constrained();
            $table->foreignId('user_id')->constrained();

            $table->primary(['mileage_entry_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mileage_entry_crew');
        Schema::dropIfExists('mileage_entries');
    }
};
