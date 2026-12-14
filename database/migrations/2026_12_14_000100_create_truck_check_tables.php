<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The checklist crews work through on a truck check. One today, but a
        // table of its own leaves room for separate ambulance and engine lists.
        Schema::create('checklist_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        // Every saved change to a checklist is a new version. Versions are only
        // ever added, so editing the checklist never changes a past check (A4).
        Schema::create('checklist_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_template_id')->constrained();
            $table->unsignedInteger('version');

            // The sections and items, in order:
            // [{"name": "Oxygen", "items": [{"label": "Main cylinder (PSI)", "type": "number"}]}]
            $table->jsonb('sections');

            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['checklist_template_id', 'version']);
        });

        // One submitted truck check. Crews can't edit it once it's submitted;
        // the only later change is a supervisor's review (A5, A6).
        Schema::create('truck_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();

            // Who completed it. Filled in from the signed-in account.
            $table->foreignId('user_id')->constrained();
            $table->foreignId('checklist_template_version_id')->constrained();

            // How many items failed. More than zero means the check has
            // deficiencies waiting for a supervisor's review.
            $table->unsignedSmallInteger('deficiency_count')->default(0);
            $table->timestamp('submitted_at')->index();

            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['unit_id', 'submitted_at']);
        });

        // One row per item on a submitted check. The section, label, and
        // answer type are copied from the checklist, so the check keeps the
        // questions exactly as they were asked.
        Schema::create('truck_check_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('truck_check_id')->constrained();
            $table->unsignedSmallInteger('position');
            $table->string('section');
            $table->string('label');
            $table->string('type', 20);

            // Pass / Fail / N/A items use result. Number and text items use value.
            $table->string('result', 10)->nullable();
            $table->string('value')->nullable();
            $table->text('note')->nullable();

            $table->unique(['truck_check_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('truck_check_answers');
        Schema::dropIfExists('truck_checks');
        Schema::dropIfExists('checklist_template_versions');
        Schema::dropIfExists('checklist_templates');
    }
};
