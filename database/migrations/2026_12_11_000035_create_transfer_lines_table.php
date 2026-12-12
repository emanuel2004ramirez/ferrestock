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
        Schema::create('transfer_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_id')->constrained('transfers')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('quantity', 18, 4)->unsigned()->default(0);
            $table->decimal('shipped', 18, 4)->unsigned()->default(0);
            $table->decimal('received', 18, 4)->unsigned()->default(0);
            $table->decimal('resolved', 18, 4)->unsigned()->default(0);
            $table->unique(['transfer_id', 'product_id']);
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->integer('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE transfer_lines ADD CONSTRAINT ck_transfer_lines CHECK (quantity >= shipped AND shipped >= received + resolved AND quantity > 0 AND shipped >= 0 AND received >= 0 AND resolved >= 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transfer_lines');
    }
};
