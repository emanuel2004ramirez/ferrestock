<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bin_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_id')->constrained()->restrictOnDelete();
            $table->foreignId('storage_bin_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 18, 4)->unsigned();
            $table->unique(['stock_id', 'storage_bin_id']);
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->integer('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bin_allocations');
    }
};
