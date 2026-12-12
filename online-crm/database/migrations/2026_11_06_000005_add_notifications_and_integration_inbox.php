<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        Schema::table('followup_tasks', function (Blueprint $table) {
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
        });
        Schema::create('integration_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 50)->index();
            $table->string('name', 150);
            $table->text('credentials')->nullable();
            $table->json('settings')->nullable();
            $table->boolean('is_active')->default(false);
            $table->string('status', 40)->default('AWAITING_CREDENTIALS');
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('integration_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_account_id')->constrained()->restrictOnDelete();
            $table->string('external_id', 150);
            $table->text('payload');
            $table->string('status', 30)->default('PENDING')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['integration_account_id', 'external_id']);
        });
        Schema::create('integration_field_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_account_id')->constrained()->cascadeOnDelete();
            $table->string('source_field', 100);
            $table->string('target_field', 100);
            $table->unique(['integration_account_id', 'target_field'], 'ifm_account_target_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_field_mappings');
        Schema::dropIfExists('integration_events');
        Schema::dropIfExists('integration_accounts');
        Schema::table('followup_tasks', fn (Blueprint $table) => $table->dropColumn(['reminded_at', 'escalated_at']));
        Schema::dropIfExists('notifications');
    }
};
