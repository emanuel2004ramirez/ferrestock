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
        Schema::create('purchase_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained('purchases')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('presentation_id')->nullable()->constrained('presentations')->restrictOnDelete();
            $table->string('product_sku', 190);
            $table->string('product_name', 190);
            $table->text('description');
            $table->string('unit_label', 190);
            $table->decimal('factor', 18, 4)->unsigned()->default(0);
            $table->decimal('quantity', 18, 4)->unsigned()->default(0);
            $table->decimal('base_quantity', 18, 4)->unsigned()->default(0);
            $table->decimal('unit_cost', 18, 2)->unsigned()->default(0);
            $table->decimal('received', 18, 4)->unsigned()->default(0);
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->integer('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE purchase_lines ADD CONSTRAINT ck_purchase_lines CHECK (base_quantity >= received AND factor > 0 AND quantity > 0 AND base_quantity > 0 AND unit_cost >= 0 AND received >= 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_lines');
    }
};
