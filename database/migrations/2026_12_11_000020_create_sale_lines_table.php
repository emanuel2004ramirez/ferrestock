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
        Schema::create('sale_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('presentation_id')->nullable()->constrained('presentations')->restrictOnDelete();
            $table->string('product_sku', 190);
            $table->string('product_name', 190);
            $table->text('description');
            $table->string('unit_label', 190);
            $table->decimal('factor', 18, 4)->unsigned()->default(0);
            $table->decimal('quantity', 18, 4)->unsigned()->default(0);
            $table->decimal('base_quantity', 18, 4)->unsigned()->default(0);
            $table->decimal('unit_price', 18, 2)->unsigned()->default(0);
            $table->decimal('discount', 18, 2)->unsigned()->default(0);
            $table->decimal('subtotal', 18, 2)->unsigned()->default(0);
            $table->decimal('delivered', 18, 4)->unsigned()->default(0);
            $table->decimal('cancelled', 18, 4)->unsigned()->default(0);
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->integer('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE sale_lines ADD CONSTRAINT ck_sale_lines CHECK (base_quantity >= delivered + cancelled AND factor > 0 AND quantity > 0 AND base_quantity > 0 AND unit_price >= 0 AND discount >= 0 AND subtotal >= 0 AND delivered >= 0 AND cancelled >= 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_lines');
    }
};
