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
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $server = DB::selectOne('SELECT VERSION() AS version, @@default_storage_engine AS engine');
            $maria = stripos($server->version, 'MariaDB') !== false;
            $version = preg_replace('/^5\.5\.5-/', '', $server->version);
            preg_match('/^\d+\.\d+\.\d+/', $version, $parts);
            if (strcasecmp($server->engine, 'InnoDB') !== 0 || version_compare($parts[0] ?? '0', $maria ? '10.4.0' : '8.0.16', '<')) {
                throw new RuntimeException('FerreStock requiere InnoDB con MySQL 8.0.16+ o MariaDB 10.4+.');
            }
        }

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('source', 16);
            $table->uuid('correlation_id')->index();
            $table->string('entity', 120);
            $table->unsignedBigInteger('entity_id');
            $table->string('action', 60);
            $table->json('before');
            $table->json('after');
            $table->json('fields');
            $table->json('metadata');
            $table->timestamp('occurred_at');
            $table->index(['entity', 'entity_id']);
            $table->index(['actor_id', 'occurred_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
