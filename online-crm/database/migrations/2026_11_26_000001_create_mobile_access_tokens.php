<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('password_stamp', 64);
            $table->string('device_name', 100);
            $table->text('push_token')->nullable();
            $table->string('push_token_hash', 64)->nullable()->unique();
            $table->boolean('notifications_enabled')->default(false);
            $table->timestamp('expires_at')->useCurrent()->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
        Schema::create('mobile_reminder_acks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->unsignedBigInteger('record_id');
            $table->timestamp('scheduled_at')->useCurrent();
            $table->string('response', 10);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'kind', 'record_id', 'scheduled_at'], 'mobile_reminder_identity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_reminder_acks');
        Schema::dropIfExists('mobile_access_tokens');
    }
};
