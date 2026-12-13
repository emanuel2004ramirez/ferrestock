<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Solicitudes que envía el público desde el catálogo. No tienen autor autenticado,
     * por eso registran quién las atendió en lugar de created_by.
     */
    public function up(): void
    {
        Schema::create('quote_requests', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('phone', 30);
            $table->string('note', 500)->nullable();
            $table->json('items');
            $table->decimal('total', 18, 2)->unsigned();
            $table->enum('status', ['pending', 'quoted', 'dismissed'])->default('pending');
            $table->foreignId('quote_id')->nullable()->constrained('quotes')->restrictOnDelete();
            $table->foreignId('handled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('handled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quote_requests');
    }
};
