# Textos legales

Textos que firma el trabajador una sola vez, al registrarse, y que cubren todas sus órdenes; si la orden requiere
acompañante, los firma él en cada una (HC-F1-06; decisión del 16 de diciembre de 2026). Uno por carpeta:

- `consentimiento_examen/`: consentimiento informado del examen.
- `autorizacion_datos/`: autorización de tratamiento de datos personales (Ley 1581 de 2012).

Cada versión es un archivo `v{n}.md` con un encabezado (`titulo` y `borrador`) y el texto, en párrafos
separados por una línea en blanco. `TextosLegalesSeeder` (corre con `php artisan db:seed`) los publica en la
tabla `textos_legales`, y se firma siempre la versión más alta de cada tipo.

**Una versión publicada no se edita.** Para cambiar un texto se crea el archivo siguiente (`v2.md`); si se
modifica uno ya publicado, el seeder se detiene con un error. Lo ya firmado conserva la versión exacta.

`borrador: true` marca un texto sin aprobación legal: se muestra con un aviso y en producción no se puede
firmar. Los `v1.md` actuales son textos de prueba; los definitivos los entrega el asesor (pendiente de
HC-F1-06) y van como `v2.md` con `borrador: false`.
