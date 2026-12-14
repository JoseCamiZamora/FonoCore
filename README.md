# FonoCore

Historia clínica de fonoaudiología ocupacional (piloto): registro, agenda, HC de Audiometría Tamiz y Evaluación de la Voz, reportes PDF y portal de empresa.

Aplicación Laravel monolítica (Blade + Livewire) sobre **PostgreSQL**. Antes de programar, lee:

- [`CLAUDE.md`](CLAUDE.md): reglas inquebrantables, arquitectura y convenciones de base de datos.
- [`docs/plan-implementacion.md`](docs/plan-implementacion.md): plan técnico, modelo de datos y fases.
- [`docs/analisis-referencia-simeon.md`](docs/analisis-referencia-simeon.md): campos clínicos de referencia.

## Requisitos

| Herramienta | Versión | Notas |
| --- | --- | --- |
| PHP | 8.4 o superior | Extensiones: `pdo_pgsql`, `pgsql`, `intl`, `mbstring`, `openssl`, `fileinfo`, `zip`, `gd`, `sodium` |
| Composer | 2.x | |
| Node.js | 22 o superior | Para compilar los assets con Vite |
| Docker | Docker Desktop o Engine con Compose | Levanta PostgreSQL 17 en local |

En Windows con XAMPP, las extensiones se activan quitando el `;` de las líneas `extension=pdo_pgsql`, `extension=pgsql`, `extension=intl`, `extension=gd` y `extension=sodium` en `C:\xampp\php\php.ini`. Verifica con `php -m`.

## Puesta en marcha

```bash
# 1. Dependencias
composer install
npm ci

# 2. Entorno
cp .env.example .env
php artisan key:generate
# Edita .env y define DB_PASSWORD con una contraseña propia.
# Si el puerto 5432 ya está ocupado (otro PostgreSQL), cambia DB_PORT, por ejemplo a 5433.

# 3. Base de datos (crea "fonocore" y "fonocore_test")
docker compose up -d --wait

# 4. Esquema, roles y catálogos base (en local también carga pacientes y órdenes inventados)
php artisan migrate --seed

# 5. Primer usuario (no hay registro público)
php artisan fonocore:crear-super-admin
# Los demás usuarios los crea el Super admin en /admin/usuarios y reciben un correo para crear
# su contraseña. En local (MAIL_MAILER=log) el correo queda en storage/logs/laravel.log:
# copie de ahí el enlace /bienvenida/... para probar el primer ingreso.

# 6. Compilar assets y levantar todo (servidor, cola, logs y Vite)
npm run build
composer run dev
```

La aplicación queda en <http://localhost:8000>.

## Pruebas

```bash
composer test                                   # toda la suite (limpia la config cacheada antes)
php artisan test --filter=EntornoTest           # una clase o prueba
./vendor/bin/pint                               # formato
```

Las pruebas usan **siempre** la base `fonocore_test` (definida en `phpunit.xml`), nunca la de desarrollo. `tests/TestCase.php` detiene la ejecución si detecta otra base, por ejemplo cuando la configuración quedó cacheada con `config:cache`.

## Base de datos local

- PostgreSQL 17 en Docker (`compose.yaml`), con zona horaria `America/Bogota`. Solo escucha en `127.0.0.1`.
- Los datos viven en el volumen `fonocore_fonocore-pgsql`. Para empezar de cero, **borrando todo**: `docker compose down -v && docker compose up -d --wait && php artisan migrate`.
- La base de pruebas la crea `docker/pgsql/init/01-crear-base-pruebas.sh`, y solo la primera vez que se crea el volumen.
- Consola SQL: `docker compose exec pgsql psql -U fonocore -d fonocore`.

## Producción

Se despliega en Laravel Cloud con su PostgreSQL administrado. Ahí `DB_SSLMODE=require`, `APP_ENV=production` y `APP_DEBUG=false`. `compose.yaml` es solo para desarrollo.
