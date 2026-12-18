<?php

namespace App\Console\Commands;

use App\Enums\Rol;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Crea un usuario Super admin. Es la única forma de crear el primer usuario de un entorno,
 * porque el registro público está desactivado. La contraseña se pide oculta y nunca
 * se recibe como argumento (no queda en el historial de la terminal ni en archivos).
 */
class CrearSuperAdmin extends Command
{
    protected $signature = 'fonocore:crear-super-admin';

    protected $description = 'Crea un usuario con rol Super admin (pide los datos en la consola)';

    public function handle(): int
    {
        $this->callSilently('db:seed', ['--class' => RolesYPermisosSeeder::class, '--force' => true]);

        $datos = [
            'name' => trim((string) $this->ask('Nombre completo')),
            'email' => mb_strtolower(trim((string) $this->ask('Correo electrónico'))),
            'password' => (string) $this->secret('Contraseña (mínimo 12 caracteres, mayúsculas, minúsculas, números y símbolos)'),
            'password_confirmation' => (string) $this->secret('Confirma la contraseña'),
        ];

        $validador = Validator::make($datos, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc,filter', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], attributes: [
            'name' => 'nombre',
            'email' => 'correo',
            'password' => 'contraseña',
        ]);

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $usuario = DB::transaction(function () use ($datos) {
            $usuario = new User([
                'name' => $datos['name'],
                'email' => $datos['email'],
                'password' => $datos['password'],
            ]);
            $usuario->email_verified_at = now();
            $usuario->save();

            $usuario->assignRole(Rol::SuperAdmin->value);

            return $usuario;
        });

        $this->info("Super admin creado: {$usuario->email}");

        return self::SUCCESS;
    }
}
