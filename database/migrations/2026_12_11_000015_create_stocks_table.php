<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->decimal('physical', 18, 4)->unsigned()->default(0);
            $table->decimal('reserved', 18, 4)->unsigned()->default(0);
            $table->decimal('damaged', 18, 4)->unsigned()->default(0);
            $table->decimal('minimum', 18, 4)->unsigned()->default(0);
            $table->unique(['product_id', 'location_id']);
            $table->index(['location_id', 'product_id']);
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->integer('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE stocks ADD CONSTRAINT ck_stocks CHECK (physical >= reserved + damaged AND physical >= 0 AND reserved >= 0 AND damaged >= 0 AND minimum >= 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stocks');
    }
};
