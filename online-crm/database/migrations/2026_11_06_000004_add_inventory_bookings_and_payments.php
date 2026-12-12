<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('phase', 50)->default('');
            $table->string('number', 50);
            $table->decimal('area_sqft', 12, 2);
            $table->string('facing', 50)->nullable();
            $table->decimal('road_width', 8, 2)->nullable();
            $table->decimal('price_per_sqft', 14, 2);
            $table->decimal('total_price', 16, 2);
            $table->string('status', 20)->default('Available')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'phase', 'number']);
        });
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('plot_id')->constrained()->restrictOnDelete();
            $table->foreignId('active_plot_id')->nullable()->unique()->constrained('plots')->restrictOnDelete();
            $table->foreignId('sales_executive_id')->constrained('users')->restrictOnDelete();
            $table->date('booking_date')->index();
            $table->decimal('booking_amount', 16, 2);
            $table->decimal('total_sale_value', 16, 2);
            $table->string('status', 20)->default('CONFIRMED')->index();
            $table->string('idempotency_key', 100)->unique();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 16, 2);
            $table->date('paid_on')->index();
            $table->string('method', 30);
            $table->string('reference', 150)->unique();
            $table->string('kind', 20)->default('COLLECTION');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('plots');
    }
};
