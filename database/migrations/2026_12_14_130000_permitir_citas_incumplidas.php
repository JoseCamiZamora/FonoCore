<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Estado "incumplida" de la cita (HC-F2-02): el trabajador no se presentó. Queda en la cita porque sus exámenes
 * se pueden volver a agendar (decisión del 14 de diciembre de 2026) y entonces pasan a una cita nueva.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE citas DROP CONSTRAINT citas_estado_check');
        DB::statement("ALTER TABLE citas ADD CONSTRAINT citas_estado_check CHECK (estado IN ('programada', 'cancelada', 'incumplida'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE citas DROP CONSTRAINT citas_estado_check');
        DB::statement("ALTER TABLE citas ADD CONSTRAINT citas_estado_check CHECK (estado IN ('programada', 'cancelada'))");
    }
};
