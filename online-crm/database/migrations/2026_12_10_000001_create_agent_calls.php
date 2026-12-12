<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('agent_calls')) { return; }
        Schema::create('agent_calls', function (Blueprint $table) {
            $table->id();
            $table->string('client_id', 100)->unique();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('dial_status', 30);
            $table->string('result', 30)->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->timestamp('started_at')->useCurrent()->index();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'started_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('agent_calls'); }
};
