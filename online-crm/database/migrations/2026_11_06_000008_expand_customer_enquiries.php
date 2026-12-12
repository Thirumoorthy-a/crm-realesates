<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('merged_into_id')->nullable()->constrained('customers')->restrictOnDelete();
        });
        Schema::table('leads', function (Blueprint $table) {
            $table->dropUnique(['phone_normalized']);
            $table->index('phone_normalized');
            $table->string('open_identity_key', 64)->nullable()->unique();
        });
        DB::table('leads')->whereNotIn('stage', ['CLOSED_WON', 'CLOSED_LOST', 'DISQUALIFIED'])->orderBy('id')->chunkById(200, function ($leads) {
            foreach ($leads as $lead) {
                DB::table('leads')->where('id', $lead->id)->update(['open_identity_key' => hash('sha256', $lead->customer_id.':'.($lead->project_id ?? 'none'))]);
            }
        });
    }

    public function down(): void
    {
        // Downgrade would discard valid multi-project enquiries. Refuse rather than delete data.
        throw new RuntimeException('This data-preserving migration cannot be automatically downgraded. Restore a tested backup for a full downgrade.');
    }
};
