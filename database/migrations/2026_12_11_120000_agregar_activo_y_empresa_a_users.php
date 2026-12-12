<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usuarios activos e inactivos (plan §4.3) y empresa de los usuarios del portal (plan §3.3).
 * Un usuario inactivo no inicia sesión y pierde la sesión abierta. Nunca se borra.
 * empresa_id solo lo llevan los usuarios con rol Empresa; lo exige la Acción que los guarda,
 * porque los roles viven en otras tablas (spatie) y un CHECK no los ve.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('activo')->default(true)->index()->after('password');
            $table->foreignId('empresa_id')->nullable()->after('activo')->constrained('empresas');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('empresa_id');
            $table->dropColumn('activo');
        });
    }
};
