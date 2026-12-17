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
| `sugerencia` | Solo en `opcion`: regla que propone la respuesta (`clasificacion_derecho`, `clasificacion_izquierdo`, `interpretacion`, `comparacion_base`, `nueva_base`, `interpretacion_vhi10`). Las opciones deben ser exactamente los valores de la regla; cada regla va en un solo campo |
| `certificado` | Lo que el campo lleva al certificado de la empresa: `resultado` (una opción obligatoria y sin condición, con `resultados`) o `restricciones` (un `texto_largo`). **Un campo que no lo dice, no sale** |
| `resultados` | Con `"certificado": "resultado"`: qué lee la empresa con cada opción (`normal`, `anormal`, `no_concluyente`) |
| `impreso` | `false` en un campo que solo dice cómo armar el PDF de la historia: no se imprime. Sin la propiedad, sale |

Tipos: `opcion`, `casillas`, `texto`, `texto_largo`, `numero`, `fecha` y `filas`.

## Componentes propios

Un bloque puede llevar `"widget"`: se pinta antes de sus campos, y el bloque puede no tener campos. Cada uno va una
sola vez por plantilla. Sus datos no van en las respuestas.

| Widget | Qué es | Dónde se guarda |
| --- | --- | --- |
| `equipo` | Audiómetro, con aviso si la calibración está vencida | `examenes.equipo_id` |
| `umbrales` | Tabla de umbrales de vía aérea y audiograma | `audiometria_umbrales` |
| `resultados_audiometria` | PTA, SAL, ELI y Larsen | `examenes.calculos`, al cerrar |
| `comparacion_base` | Comparación con la audiometría base vigente | `examenes.calculos`, al cerrar |
| `diagnostico` | Diagnósticos con CIE-11 y CIE-10, tipo, origen y observaciones | `diagnosticos` |
| `recomendaciones` | Recomendaciones del catálogo del tipo de examen | `examen_recomendaciones` |
| `vhi10` | Cuestionario VHI-10. El bloque lleva `preguntas`: las 10, en orden, con `texto` y `dominio` (`funcional`, `fisico`, `emocional`) | `vhi10_respuestas` |
| `resultado_vhi10` | Puntaje total y por dominio | `examenes.calculos`, al cerrar |
| `remisiones` | Remisiones del catálogo del tipo de examen, con su motivo | `examen_remisiones` |

Los resultados, la comparación y los campos con `sugerencia` de audiometría necesitan el bloque `umbrales`; el resultado
y la interpretación del VHI-10, el bloque `vhi10`. Una plantilla no lleva los dos.
Para cerrar se exigen el audiómetro, todos los umbrales y el diagnóstico principal con su CIE-11 (y la CIE-10 durante la transición); en Voz, las 10 respuestas del VHI-10 y el motivo de cada remisión. Las claves `equipo_id`, `umbrales`, `diagnosticos`, `recomendaciones`, `vhi10`, `remisiones` y `examen` no se pueden usar en campos.

## Pendiente

`tamiz/v1.json` es un borrador con las secciones de campos simples. `tamiz/v2.json` (HC-F3-03), también borrador,
agrega el audiómetro, los umbrales con el audiograma, los resultados, la comparación con la base y la clasificación
audiológica con sugerencias. `tamiz/v3.json` (HC-F3-04), también borrador, agrega el diagnóstico y las recomendaciones:
es la que revisa la profesional. `voz/v1.json` (HC-F4-01), borrador: faltan su aprobación, la redacción definitiva de
las preguntas del VHI-10 y el punto de corte.

`tamiz/v4.json` y `voz/v2.json` (HC-F5-01), también borradores, agregan las restricciones y lo que lee la empresa en el
certificado. `voz/v3.json` (HC-F4-02), borrador, toma de un informe de SIMEON la redacción y el orden de las preguntas del
VHI-10. `tamiz/v5.json` y `voz/v4.json` (HC-F5-05), borradores: Tamiz deja de pedir la fuente de la exposición, que ya está
en la orden, y cambian tres etiquetas. La profesional revisa estas dos; sus cambios van en la versión siguiente
(`docs/datos-profesional.md`).
