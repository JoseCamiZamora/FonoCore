<?php

namespace Database\Seeders;

use App\Enums\Permiso;
use App\Enums\Rol;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Crea o actualiza roles y permisos a partir de App\Enums\Rol y App\Enums\Permiso.
 * Es idempotente y seguro en producción: se puede ejecutar en cada despliegue.
 * Solo sincroniza la matriz; nunca toca qué usuario tiene qué rol.
 */
class RolesYPermisosSeeder extends Seeder
{
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        DB::transaction(function () {
            foreach (Permiso::cases() as $permiso) {
                Permission::findOrCreate($permiso->value, 'web');
            }

            foreach (Rol::cases() as $rol) {
                Role::findOrCreate($rol->value, 'web')
                    ->syncPermissions(array_map(fn (Permiso $p) => $p->value, $rol->permisos()));
            }
        });

        $registrar->forgetCachedPermissions();
    }
}
