<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| La agenda, el inicio y los pendientes de cada profesional filtran los exámenes por profesional y estado.
| PostgreSQL no indexa solo las claves foráneas (revisión general HC-F5-07, prueba de volumen).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examenes', function (Blueprint $table) {
            $table->index(['profesional_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::table('examenes', function (Blueprint $table) {
            $table->dropIndex(['profesional_id', 'estado']);
        });
    }
};
