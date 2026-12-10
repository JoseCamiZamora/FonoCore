<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bitácora de auditoría (CLAUDE.md §2.5): quién, qué, cuándo, valor anterior y nuevo.
 * El nombre de la tabla sale de config/audit.php (drivers.database.table = auditoria).
 * Los registros son inmutables: un trigger de PostgreSQL rechaza UPDATE y DELETE.
 */
return new class extends Migration
{
    public function up(): void
    {
        $connection = config('audit.drivers.database.connection', config('database.default'));
        $tabla = config('audit.drivers.database.table', 'auditoria');

        Schema::connection($connection)->create($tabla, function (Blueprint $table) {
            $morphPrefix = config('audit.user.morph_prefix', 'user');

            $table->bigIncrements('id');
            $table->string($morphPrefix.'_type')->nullable();
            $table->unsignedBigInteger($morphPrefix.'_id')->nullable();
            $table->string('event');
            $table->morphs('auditable');
            $table->jsonb('old_values')->nullable();
            $table->jsonb('new_values')->nullable();
            $table->text('url')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->string('user_agent', 1023)->nullable();
            $table->string('tags')->nullable();
            $table->timestampsTz();

            $table->index([$morphPrefix.'_id', $morphPrefix.'_type']);
            $table->index('created_at');
        });

        DB::connection($connection)->unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION auditoria_inmutable() RETURNS trigger
            LANGUAGE plpgsql AS \$\$
            BEGIN
                RAISE EXCEPTION 'La tabla % es de solo inserción: los registros de auditoría no se modifican ni se borran.', TG_TABLE_NAME;
            END;
            \$\$;

            CREATE TRIGGER {$tabla}_inmutable
                BEFORE UPDATE OR DELETE ON {$tabla}
                FOR EACH ROW EXECUTE FUNCTION auditoria_inmutable();
            SQL);
    }

    public function down(): void
    {
        $connection = config('audit.drivers.database.connection', config('database.default'));
        $tabla = config('audit.drivers.database.table', 'auditoria');

        Schema::connection($connection)->drop($tabla);
        DB::connection($connection)->unprepared('DROP FUNCTION IF EXISTS auditoria_inmutable()');
    }
};
