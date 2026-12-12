<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Las instalaciones anteriores ya ejecutaron la migración original de usuarios. */
    public function shouldRun(): bool
    {
        return ! Schema::hasColumn('users', 'role') && ! Schema::hasColumn('users', 'active');
    }

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'cashier', 'warehouse'])->nullable();
            $table->boolean('active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'active']);
        });
    }
};
