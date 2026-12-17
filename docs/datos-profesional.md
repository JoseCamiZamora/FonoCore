# Datos que entrega la profesional

Lo que falta para que FonoCore deje de usar valores de prueba, y dónde se carga cada cosa. Mientras falte algo, las
historias salen marcadas «Sin validez» y las plantillas en borrador no se pueden usar en producción.

Los casos y los documentos de ejemplo se reciben **sin nombres, documentos ni otro dato que identifique a alguien**.

| # | Dato | Dónde se carga | Al terminar |
| --- | --- | --- | --- |
| 1 | IPS: razón social, NIT, código de habilitación, dirección, teléfono | `.env` (`IPS_*`) | `php artisan config:clear` |
| 2 | Logo de la IPS (PNG) | `resources/ips/logo.png` | |
| 3 | Nombre, registro, especialidad y firma de la profesional | `/admin/profesionales` | |
| 4 | Audiómetros: nombre, serie, fechas de calibración y de vencimiento | `/admin/equipos` | |
| 5 | Cortes de SAL, ELI, presbiacusia, Larsen y GATISST; límite normal; valor de una «no respuesta»; comparación con la base | `config/clinico.php`, `audiometria` | `'simulados' => false` |
| 6 | 10 casos reales de audiometría | `tests/Fixtures/audiometria/casos-reales.json` | Pasos en su `LEEME.md` |
| 7 | Punto de corte del VHI-10 | `config/clinico.php`, `vhi10` | `'simulados' => false` |
| 8 | Visto bueno a las 10 preguntas, ya con la redacción de SIMEON (`voz/v3.json`), y nombres de la interpretación | `plantillas/voz/v4.json`, si cambia algo | `php artisan plantillas:publicar` |
| 9 | 5 casos reales de voz | `tests/Fixtures/voz/casos-reales.json` | Pasos en su `LEEME.md` |
| 10 | Campos que sobran, faltan o dejan de ser obligatorios | `plantillas/tamiz/v5.json` y `plantillas/voz/v4.json` | `"borrador": false` al aprobarlas |
| 11 | Resultado que ve la empresa con cada interpretación | `"resultados"` del campo, en la plantilla nueva | |
| 12 | Recomendaciones y remisiones, y cuáles salen en el certificado | `/admin/catalogos` | |
| 13 | Aprobación del PDF de la historia y del certificado | Vistas de `resources/views/pdf` | |
| 14 | Textos del consentimiento y de la autorización de datos, y si una sola firma del paciente cubre todas sus evaluaciones (con el asesor) | `resources/textos-legales` (ver su `LEEME.md`) | |
| 15 | Fecha de fin de la CIE-10 y plazo de conservación (con el asesor) | `.env`, `CLINICO_CIE10_HASTA` | |
| 16 | Turnos, rangos salariales y fuentes de exposición | `/admin/catalogos` | Guion en `prompts/HC-F1-08.md` |
| 17 | Qué cuestionario da el «Tamizaje de voz» en puntos (clase 1 hasta 80) y si va en la historia | Plantilla nueva de Voz | |
| 18 | Nombre del resultado del VHI-10 en 0: SIMEON imprime «Leve» | Plantilla nueva de Voz | |

**Una plantilla publicada no se edita:** los cambios van en el archivo de la versión siguiente. Las historias ya
cerradas conservan la suya.

Después de cargar los puntos 5 a 11: `composer test`. Si un caso real no da lo mismo, se revisa la regla con la
profesional; no se ajusta el caso.
