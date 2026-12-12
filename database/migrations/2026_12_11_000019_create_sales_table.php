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
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained('quotes')->restrictOnDelete();
            $table->enum('status', ['draft', 'confirmed', 'voided']);
            $table->dateTime('confirmed_at')->nullable();
            $table->decimal('total', 18, 2)->unsigned()->default(0);
            $table->text('reason')->nullable();
            $table->unique('quote_id');
            $table->index(['status', 'confirmed_at']);
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->integer('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE sales ADD CONSTRAINT ck_sales CHECK (total >= 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
