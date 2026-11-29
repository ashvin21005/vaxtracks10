<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vaccine_inventory_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vaccine_inventory_id')->constrained('vaccine_inventory')->cascadeOnDelete();
            $table->string('batch_code', 120);
            $table->date('received_at');
            $table->date('expires_at')->nullable();
            $table->unsignedInteger('allocated_quantity');
            $table->unsignedInteger('remaining_quantity');
            $table->string('source', 50)->default('MANUAL');
            $table->timestamps();
            $table->unique(['vaccine_inventory_id', 'batch_code'], 'vaccine_batch_inventory_code_unique');
            $table->index(['expires_at', 'remaining_quantity'], 'vaccine_batch_expiry_remaining_idx');
        });

        Schema::create('vaccine_inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vaccine_inventory_id')->constrained('vaccine_inventory')->cascadeOnDelete();
            $table->foreignId('vaccine_inventory_batch_id')->nullable()
                ->constrained('vaccine_inventory_batches')->nullOnDelete();
            $table->foreignId('immunization_record_id')->nullable()
                ->constrained('immunization_records')->nullOnDelete();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('movement_type', 60);
            $table->integer('quantity_change');
            $table->unsignedInteger('inventory_quantity_before');
            $table->unsignedInteger('inventory_quantity_after');
            $table->unsignedInteger('batch_quantity_before')->nullable();
            $table->unsignedInteger('batch_quantity_after')->nullable();
            $table->timestamp('occurred_at');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['vaccine_inventory_id', 'occurred_at'], 'vaccine_movement_inventory_time_idx');
            $table->index(['vaccine_inventory_batch_id', 'occurred_at'], 'vaccine_movement_batch_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vaccine_inventory_movements');
        Schema::dropIfExists('vaccine_inventory_batches');
    }
};
