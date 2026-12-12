<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->default('');
            $table->string('phone', 40)->default('');
            $table->string('phone_normalized', 32)->nullable()->unique();
            $table->string('alternate_phone', 40)->nullable();
            $table->string('whatsapp', 40)->nullable();
            $table->string('email', 254)->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('lead_number', 30)->nullable()->unique();
            $table->string('stage', 40)->default('NEW')->index();
            $table->string('priority', 10)->default('Medium')->index();
            $table->decimal('budget_min', 16, 2)->nullable();
            $table->decimal('budget_max', 16, 2)->nullable();
            $table->string('plot_size', 100)->nullable();
            $table->string('facing', 50)->nullable();
            $table->string('preferred_location', 200)->nullable();
            $table->string('purchase_timeline', 100)->nullable();
            $table->text('lost_reason')->nullable();
        });
        Schema::create('lead_enquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->string('source', 40);
            $table->string('campaign', 200)->nullable();
            $table->string('external_id', 200)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
        Schema::create('lead_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('method', 40);
            $table->text('reason');
            $table->string('idempotency_key', 100)->unique();
            $table->timestamps();
        });
        DB::table('leads')->orderBy('id')->chunkById(200, function ($leads) {
            foreach ($leads as $lead) {
                $customer = DB::table('customers')->insertGetId(['name' => $lead->name, 'phone' => $lead->phone, 'phone_normalized' => $lead->phone_normalized, 'email' => $lead->email, 'created_at' => now(), 'updated_at' => now()]);
                $stage = match ($lead->status) {
                    'Contacted' => 'CONTACTED', 'Qualified' => 'INTERESTED', 'Won' => 'CLOSED_WON', 'Lost' => 'CLOSED_LOST', default => 'NEW'
                };
                DB::table('leads')->where('id', $lead->id)->update(['customer_id' => $customer, 'lead_number' => 'LD-'.str_pad((string) $lead->id, 6, '0', STR_PAD_LEFT), 'stage' => $stage]);
                DB::table('lead_enquiries')->insert(['lead_id' => $lead->id, 'source' => $lead->source, 'campaign' => $lead->campaign, 'created_at' => $lead->created_at, 'updated_at' => $lead->updated_at]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_assignments');
        Schema::dropIfExists('lead_enquiries');
        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn(['lead_number', 'stage', 'priority', 'budget_min', 'budget_max', 'plot_size', 'facing', 'preferred_location', 'purchase_timeline', 'lost_reason']);
        });
        Schema::dropIfExists('customers');
    }
};
