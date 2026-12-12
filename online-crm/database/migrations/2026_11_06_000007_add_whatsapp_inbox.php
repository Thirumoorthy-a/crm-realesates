<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('whatsapp_opted_out_at')->nullable();
            $table->timestamp('whatsapp_opted_in_at')->nullable();
        });
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_id', 512);
            $table->string('external_key', 64);
            $table->string('phone', 40)->index();
            $table->string('contact_name', 150)->nullable();
            $table->string('type', 40);
            $table->text('body')->nullable();
            $table->json('referral')->nullable();
            $table->timestamp('sent_at')->index();
            $table->timestamps();
            $table->unique(['integration_account_id', 'external_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['whatsapp_opted_out_at', 'whatsapp_opted_in_at']));
    }
};
