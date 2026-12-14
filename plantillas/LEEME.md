# Plantillas de examen

Una carpeta por examen (el `codigo` de `tipos_examen`) y un archivo por versión: `tamiz/v1.json`, `tamiz/v2.json`...
Las publica `php artisan plantillas:publicar` (también `php artisan db:seed`) en la tabla `plantillas_examen`.

**Una versión publicada no se edita:** cada historia guarda la versión exacta con la que se diligenció. Para
cambiar algo se crea el archivo siguiente; si se modifica uno ya publicado, el comando se detiene con un error.

`"borrador": true` marca una plantilla sin la aprobación de la profesional: se muestra con un aviso y en
producción no se puede usar.

## Estructura

Plantilla → `secciones` → `bloques` → `campos`. Las claves de campo no se repiten en toda la plantilla.

| Propiedad del campo | Uso |
| --- | --- |
| `clave`, `tipo`, `etiqueta` | Obligatorias. `clave` en minúsculas con guion bajo: es como se guarda la respuesta |
| `obligatorio` | Se exige al cerrar; nunca al guardar el borrador |
| `opciones` | De `opcion` y `casillas`: `[{"valor", "texto"}]`, o el nombre de una de las `listas` de la plantilla |
| `estilo: "botones"` | Muestra una `opcion` como botones (Negativo / Positivo) |
| `min`, `max`, `paso` | Rango de un `numero`; `max` también limita caracteres de un texto y filas |
| `si` | `{"campo", "valor"}`: el campo solo aplica si otro tiene ese valor |
| `columnas` | Campos de cada fila, en los de tipo `filas` |
| `ayuda` | Texto corto debajo del campo |

Tipos: `opcion`, `casillas`, `texto`, `texto_largo`, `numero`, `fecha` y `filas`.

## Pendiente

`tamiz/v1.json` es un borrador con las secciones de campos simples. `tamiz/v2.json` (HC-F3-03) agrega equipo,
umbrales, diagnóstico y recomendaciones, y es la que revisa la profesional. Voz llega en F4.
