<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * RefreshDatabase borra y recrea el esquema. Esta guarda impide que eso
     * ocurra sobre una base que no sea de pruebas (por ejemplo, si la
     * configuración quedó cacheada con los valores de desarrollo).
     * Se valida aquí porque corre antes de que cualquier trait toque la base.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $conexion = $app['config']->get('database.default');
        $base = (string) $app['config']->get("database.connections.{$conexion}.database");

        if ($conexion !== 'pgsql' || ! str_ends_with($base, '_test')) {
            throw new RuntimeException(sprintf(
                'Las pruebas solo corren sobre una base PostgreSQL terminada en "_test"; se recibió "%s" (%s). Ejecuta "php artisan config:clear".',
                $base,
                $conexion,
            ));
        }

        return $app;
    }
}
