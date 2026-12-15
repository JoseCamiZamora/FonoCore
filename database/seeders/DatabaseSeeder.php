<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Datos de referencia del sistema. Todos los seeders son idempotentes.
     * En staging y producción no crea usuarios: el primero se crea con "php artisan fonocore:crear-super-admin".
     */
    public function run(): void
    {
        $this->call([
            RolesYPermisosSeeder::class,
            CatalogosBaseSeeder::class,
            CatalogosOficialesSeeder::class,
            TextosLegalesSeeder::class,
            PlantillasSeeder::class,
        ]);

        // Solo en local y pruebas: códigos de CIE-10 y CUOC para pruebas rápidas, y pacientes y órdenes inventados.
        if (app()->environment(['local', 'testing'])) {
            $this->call([CatalogosEjemploSeeder::class, DatosEjemploSeeder::class]);
        }
    }
}
