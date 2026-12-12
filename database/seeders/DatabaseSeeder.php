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
            TextosLegalesSeeder::class,
        ]);

        // Solo en local y pruebas: unos pocos códigos reales de CIE-10 y CUOC para pruebas rápidas.
        if (app()->environment(['local', 'testing'])) {
            $this->call(CatalogosEjemploSeeder::class);
        }
    }
}
