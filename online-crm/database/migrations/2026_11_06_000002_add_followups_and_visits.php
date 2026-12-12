<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('followup_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('due_at')->index();
            $table->string('type', 30);
            $table->string('status', 20)->default('PENDING')->index();
            $table->text('remarks')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['assigned_user_id', 'status', 'due_at']);
        });
        Schema::create('lead_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('followup_task_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 40);
            $table->string('outcome', 60)->nullable();
            $table->text('remarks')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('scheduled_at')->index();
            $table->string('status', 20)->default('SCHEDULED')->index();
            $table->string('pickup_point', 250)->nullable();
            $table->boolean('transport_required')->default(false);
            $table->text('notes')->nullable();
            $table->text('feedback')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
        Schema::dropIfExists('lead_activities');
        Schema::dropIfExists('followup_tasks');
    }
};
