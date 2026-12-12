<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable()->after('role')->constrained()->nullOnDelete();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->default('');
            $table->string('phone', 40)->default('');
            $table->string('phone_normalized', 32)->nullable()->unique();
            $table->string('email', 254)->default('');
            $table->string('source', 40)->index();
            $table->string('campaign', 200)->default('');
            $table->text('inquiry');
            $table->string('status', 20)->default('New')->index();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['created_at', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['team_id']);
        });

        Schema::dropIfExists('teams');
    }
};
