<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->string('reference', 190);
            $table->string('public_id', 190);
            $table->enum('status', ['pending', 'preparing', 'ready', 'partial', 'delivered', 'cancelled']);
            $table->foreignId('prepared_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('prepared_at')->nullable();
            $table->dateTime('ready_at')->nullable();
            $table->unique('reference');
            $table->unique('public_id');
            $table->index(['location_id', 'status']);
            $table->index(['sale_id', 'location_id', 'status']);
            $table->date('queue_date')->nullable();
            $table->unsignedInteger('queue_number')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->unique(['location_id', 'queue_date', 'queue_number']);
            $table->char('qr_token_hash', 64)->nullable()->unique();
            $table->dateTime('qr_expires_at')->nullable();
            $table->dateTime('qr_revoked_at')->nullable();
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->integer('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dispatches');
    }
};
