<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Búsqueda de texto en español (CLAUDE.md §4):
 * - unaccent: "Jose" encuentra "José".
 * - pg_trgm: índices GIN para buscar fragmentos ("%ruido%") sin recorrer toda la tabla.
 * - f_unaccent(): envoltura IMMUTABLE de unaccent, necesaria para poder indexarla.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE EXTENSION IF NOT EXISTS unaccent;
            CREATE EXTENSION IF NOT EXISTS pg_trgm;

            CREATE OR REPLACE FUNCTION f_unaccent(text) RETURNS text
                LANGUAGE sql IMMUTABLE PARALLEL SAFE STRICT
                AS $$ SELECT public.unaccent('public.unaccent'::regdictionary, $1) $$;
            SQL);
    }

    public function down(): void
    {
        // Las extensiones se dejan instaladas: otras bases u objetos pueden depender de ellas.
        DB::unprepared('DROP FUNCTION IF EXISTS f_unaccent(text)');
    }
};
