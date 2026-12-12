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
        Schema::create('transfer_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_receipt_id')->constrained('transfer_receipts')->restrictOnDelete();
            $table->foreignId('transfer_line_id')->constrained('transfer_lines')->restrictOnDelete();
            $table->decimal('quantity', 18, 4)->unsigned()->default(0);
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->integer('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE transfer_receipt_lines ADD CONSTRAINT ck_transfer_receipt_lines CHECK (quantity > 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transfer_receipt_lines');
    }
};
