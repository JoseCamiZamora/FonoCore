<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Datos de referencia del sistema. Todos los seeders son idempotentes.
     * No crea usuarios: el primer usuario se crea con "php artisan fonocore:crear-super-admin".
     */
    public function run(): void
    {
        $this->call([
            RolesYPermisosSeeder::class,
            CatalogosBaseSeeder::class,
            CatalogosOficialesSeeder::class,
        ]);

        // Solo en local y pruebas: datos de ejemplo (EPS, ARL y AFP ficticias mientras no haya fuente oficial).
        if (app()->environment(['local', 'testing'])) {
            $this->call(CatalogosEjemploSeeder::class);
        }
    }
}
