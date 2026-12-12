<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', fn (Blueprint $t) => $t->string('temperature', 10)->default('WARM')->index());
        Schema::table('leads', fn (Blueprint $t) => $t->unsignedBigInteger('sync_version')->default(1));
        Schema::table('followup_tasks', fn (Blueprint $t) => $t->unsignedBigInteger('sync_version')->default(1));
        if (! Schema::hasTable('personal_access_tokens')) {
            Schema::create('personal_access_tokens', function (Blueprint $t) {
                $t->id();
                $t->morphs('tokenable');
                $t->text('name');
                $t->string('token', 64)->unique();
                $t->text('abilities')->nullable();
                $t->timestamp('last_used_at')->nullable();
                $t->timestamp('expires_at')->nullable()->index();
                $t->timestamps();
            });
        }
        Schema::create('mobile_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('request_key', 100);
            $t->string('fingerprint', 64);
            $t->longText('response')->nullable();
            $t->unsignedSmallInteger('status')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'request_key']);
        });
        Schema::create('mobile_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('month', 7);
            $t->unsignedInteger('bookings_target')->default(0);
            $t->timestamps();
            $t->unique(['user_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_targets');
        Schema::dropIfExists('mobile_requests');
    }
};
