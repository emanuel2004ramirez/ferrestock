<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Amplía los roles sin tocar las cuentas existentes. Es incremental porque la tabla users ya
     * contiene datos; editar la migración original no actualizaría una base en uso.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['root', 'admin', 'cashier', 'warehouse', 'display'])->nullable()->change();
        });
    }

    /**
     * MySQL rechaza la reversión mientras existan cuentas root o de pantalla.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'cashier', 'warehouse'])->nullable()->change();
        });
    }
};
