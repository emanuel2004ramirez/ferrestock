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
        Schema::create('movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->string('origin_type', 190);
            $table->unsignedBigInteger('origin_id');
            $table->string('kind', 190);
            $table->decimal('quantity', 18, 4)->unsigned()->default(0);
            $table->decimal('physical_delta', 18, 4)->default(0);
            $table->decimal('reserved_delta', 18, 4)->default(0);
            $table->decimal('damaged_delta', 18, 4)->default(0);
            $table->index(['product_id', 'location_id', 'id']);
            $table->index(['origin_type', 'origin_id']);
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->integer('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE movements ADD CONSTRAINT ck_movements CHECK (quantity >= 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('movements');
    }
};
