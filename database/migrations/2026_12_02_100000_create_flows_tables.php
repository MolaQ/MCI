<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 9B — Obiegi dokumentów: multi-stage work led by one person. Every
 * step names who does it; steps of one stage run in parallel, the next
 * stage starts when all are done. A step becomes a task (with its
 * checklist) when its stage starts, so it lands in the person's To-Do,
 * calendar and reminders. Files keep every version with author and step.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flow_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->json('steps');
            $table->boolean('is_shared')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['school_id', 'is_shared']);
        });

        Schema::create('flows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('flow_templates')->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('in_progress'); // in_progress, completed, cancelled
            $table->unsignedSmallInteger('current_stage')->default(1);
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['school_id', 'status']);
            $table->index(['owner_id', 'status']);
        });

        Schema::create('flow_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flow_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('stage')->default(1);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('name', 150);
            $table->text('instructions')->nullable();
            $table->string('assignee', 40); // user:ID | group:ID | role:NAME
            $table->unsignedSmallInteger('due_days')->nullable();
            $table->json('checklist')->nullable();
            $table->string('status', 20)->default('waiting'); // waiting, active, done, skipped
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['flow_id', 'stage', 'position']);
            $table->index('assignee');
        });

        Schema::create('flow_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flow_id')->constrained()->cascadeOnDelete();
            $table->foreignId('step_id')->nullable()->constrained('flow_steps')->nullOnDelete();
            $table->string('document', 150);
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('path');
            $table->string('original_name', 200);
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->string('note', 500)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['flow_id', 'document', 'version']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('flow_step_id')->nullable()->after('workflow_request_id')->constrained('flow_steps')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('flow_step_id');
        });
        Schema::dropIfExists('flow_files');
        Schema::dropIfExists('flow_steps');
        Schema::dropIfExists('flows');
        Schema::dropIfExists('flow_templates');
    }
};
