# HC Fonoaudiología Ocupacional – Análisis de referencia (SIMEON)

> Documento original del análisis (9 dic 2026). Se conserva como referencia funcional y clínica: los listados de campos de Tamiz y Voz son la fuente para construir las plantillas. El plan técnico vigente está en [plan-implementacion.md](plan-implementacion.md).

## Alcance del barrido en SIMEON IPS

El recorrido se hizo el 9 de diciembre de 2026 en SIMEON IPS v5.0128, con el usuario de la profesional (sede SOMEB de Nariño). Fue solo de lectura: las dos historias en proceso se abrieron y se cerraron con "salir sin cerrar", sin pulsar Guardar ni Confirmar.

| Pantalla | Resultado |
| --- | --- |
| Agenda (día/semana) | Revisada |
| HC Audiometría Ocupacional Tamiz (en proceso) | Revisada completa |
| HC Evaluación Ocupacional de la Voz (en proceso) | Revisada completa |
| Buscador | Revisado (filtros) |
| Seguimiento Pendientes > Modalidad Intramural | Revisado |
| Informes: Estadísticas HC, Productividad, Reporte de Servicios, Usuarios Registrados | Revisados (filtros) |
| Formatos > Historias clínicas | Revisado (impresión por examen) |
| Clientes, Conceptos Generados, Administrativos, Consentimiento y Autorización | Sin permiso para este usuario |
| Restricciones/Recomendaciones Médicas, Riesgo Cardiovascular, Remisiones, Extramural, Telesalud | No revisados (fuera del alcance de fonoaudiología o sin datos) |

Este documento no copia nombres, documentos ni datos clínicos de pacientes; solo la estructura de las pantallas.

## Mapa funcional de SIMEON

SIMEON organiza todo alrededor de la **orden de servicio**: una orden de un trabajador trae uno o varios exámenes, cada uno con su cita en la agenda y su HC. Para fonoaudiología tiene configurados tres exámenes: Audiometría Ocupacional, Audiometría Ocupacional Tamiz y Evaluación Ocupacional de la Voz.

| Menú | Qué hace | Relevancia para el piloto |
| --- | --- | --- |
| Buscador | Busca órdenes por trabajador, No. orden, convenio, empresa usuaria, lugar y modalidad de atención, tipo de evaluación, énfasis, tipo y estado de examen; rango de fechas de hasta 4 meses | Alta (Agenda) |
| Agenda | Calendario día/semana con una tarjeta por examen: hora, estado, examen, trabajador, estado de la cita, No. orden y convenio. Clic en la tarjeta abre la HC | Alta (Agenda) |
| Seguimiento Pendientes | Exámenes sin cerrar de los últimos 180 días, en pestañas Asignados / En proceso / Incumplidos, por modalidad (intramural, extramural, telesalud); exporta e imprime | Alta (Agenda) |
| Informes y Reportes | Estadísticas HC por examen; Productividad por sede, examen, convenio, empresa y rango de 2 meses; Reporte de Servicios por tipo de atención y evaluación; Usuarios Registrados (12 meses); Clientes, Conceptos, Restricciones, Recomendaciones | Media (Reportes; estadísticas en fase 2) |
| Formatos | Impresión de Historias clínicas por examen, Consentimiento y Autorización, Remisiones | Alta (Reportes) |
| Manual de Referencia | Ayuda del sistema | Baja |

**Catálogos observados** que conviene replicar: tipo de evaluación (Pre-ingreso, Periódico, Cambio de ocupación, Egreso, Post-incapacidad, Retorno laboral, Seguimiento), énfasis (19 opciones, entre ellas Sistema Fonatorio), modalidad (intramural, extramural, telesalud) y estado de examen (Asignado, En proceso, No se presentó, Cancelado, Aplazado, Cerrado).

## Estructura de la HC: bloques comunes

| Bloque | Campos observados | Origen en el sistema propio |
| --- | --- | --- |
| Encabezado de la orden | No. orden, entorno de atención (Laboral), fecha de solicitud, tipo de examen (evaluación), énfasis, empresa convenio, empresa usuaria, actividad económica, modalidad | Módulo Registro (orden) |
| Identificación del trabajador | Foto, tipo y número de documento, nombre, grupo étnico, sexo biológico, identidad de género, nacionalidad, fecha y hora de nacimiento, edad (calculada), estado civil, composición familiar, nivel educativo, ocupación (CIUO-08 A.C.), ciudad, dirección, estrato, zona, localidad/comuna, teléfonos, correo, discapacidad y certificado, EPS, ARL, AFP | Módulo Registro (paciente) |
| Información laboral actual | Cargo a desempeñar, descripción del cargo, área, turno, rango salarial, fuente de la exposición a riesgo (desconoce / trabajador / empresa) | Módulo Registro (orden) |
| Historial de cambios | Bitácora de modificaciones del examen | Auditoría automática |
| Diagnóstico | CIE-10 principal, tipo (impresión diagnóstica / confirmado nuevo / repetido), origen (común, laboral, AT, accidente común, no aplica), estado del origen, observaciones (1000 car.) | Plantilla del examen (componente común) |
| Recomendaciones y observaciones | Lista de recomendaciones por examen (casillas) + observaciones libres | Catálogo configurable por examen |
| Cierre | Guardar (borrador), Cancelar y salir, Confirmar y cerrar historia | Flujo de estados |

Campos obligatorios en SIMEON (marcados con \*): casi toda la identificación, EPS/ARL/AFP, cargo, turno y rango salarial. Conviene validar con la profesional cuáles exige la norma y cuáles solo exige SIMEON.

> **Decisión de FonoCore (10 dic 2026):** se eliminan hora de nacimiento, estrato, localidad y comuna; ARL y AFP son opcionales; la ocupación usa CUOC. La lista final de obligatorios, opcionales y condicionales está en `plan-implementacion.md` §4.2.

## Examen 1: Audiometría Ocupacional Tamiz

El formulario tiene unos 250 campos en 12 secciones; el núcleo clínico es la tabla de umbrales por vía aérea en 8 frecuencias y su interpretación según GATISST.

| Sección | Contenido | Tipo de dato |
| --- | --- | --- |
| Exposición y protección | Fuente de la información; factores de riesgo auditivo del cargo (ruido, vibración, sustancias químicas); uso de protección auditiva (inserción, espuma, anatómicos, copa, combinaciones, otro ¿cuál?) | Casillas + texto |
| Antecedentes ocupacionales de riesgo auditivo | Tabla: empresa, cargo, tiempo, expuesto a riesgo (sí/no), usó protección (sí/no) | Tabla de filas dinámicas |
| Antecedentes auditivos familiares | Texto libre | Texto |
| Antecedentes personales generales | HTA, diabetes, parálisis facial, rinitis, rubéola, sarampión, paperas, TCE, otro | Negativo / Positivo |
| Antecedentes otológicos | Otitis repetitiva, hipoacusia, tinnitus, cirugía de oído, problemas de equilibrio, prurito, ototóxicos, otalgia | Negativo / Positivo |
| Ruido extralaboral | Servicio militar, armas de fuego, motociclismo, auriculares, tejo + observaciones | Negativo / Positivo + texto |
| Examen audiometría | Fecha y resultado de la última audiometría (o "no recuerda"); reposo auditivo (sí/no, horas); tiempo de exposición a ruido (horas) | Fecha, números |
| Equipo | Uso de cabina, audiómetro, fecha de última calibración | Catálogo + fecha |
| Otoscopia | Oído derecho e izquierdo: normal/anormal + comentario | Opción + texto |
| Audiometría base | Botón para registrar o consultar la audiometría base del trabajador | Referencia a examen anterior |
| Resumen de frecuencias | OD y OI vía aérea en 250, 500, 1000, 2000, 3000, 4000, 6000 y 8000 Hz; por celda: valor en dB + modo (masking / no respuesta). PTA por oído (500, 1000, 2000, 3000). ¿Marcar como nueva base? (sí/no) | Numérico + modo |
| Audiogramas | Gráfica OD y OI, 0–120 dB, con símbolos de vía aérea, vía ósea, masking y no respuesta | Generado |
| Escalas auditivas | ¿Registrar SAL, ELI y Larsen? Si sí: SAL (PTA 500/1000/2000), ELI (4000 Hz), Larsen | Calculado |
| Diagnóstico audiológico | Diagnóstico común (CIE-10) + clasificación por oído según GATISST: audición normal; normal para zona de lenguaje con descensos; funcional en zona de lenguaje con descensos; hipoacusia no especificada (+ descripción). Interpretación: normal bilateral / descenso unilateral / descenso bilateral. Comparación con base: sin cambios / CUAT ≥15 dB / CUAP ≥15 dB / no se compara | Opciones |
| Recomendaciones | 12 opciones: protección auditiva (>80 dB), no usar inserción hasta manejar hallazgos de CAE, capacitación, incluir en SVE, control según programa, glicerina carbonatada, lavado de oído por especialista, exámenes complementarios, remisión a ORL, valoración por médico laboral (>85 dB), audiometría de confirmación en 30 días, comparar con base, audiometría tonal (aérea-ósea) + observaciones | Casillas + texto |

## Examen 2: Evaluación Ocupacional de la Voz

La evaluación de voz es más larga que el tamiz pero casi toda de opción única; su núcleo es la valoración funcional (respiración y cualidades de la voz) y el índice VHI-10.

| Sección | Contenido | Tipo de dato |
| --- | --- | --- |
| Exposición y protección | Factores de riesgo del cargo: uso excesivo de la voz, material particulado, cambios de temperatura, sustancias químicas, ruido, estrés, vibración, otro. Protección: tapaoídos, respiratoria, otro, no requiere. Frecuencia de uso: permanente, ocasional, nunca, no aplica | Casillas + opción |
| Antecedentes ocupacionales de riesgo vocal | Tabla: empresa, cargo, años, meses, expuesto (sí/no), descripción del factor de riesgo | Filas dinámicas |
| Antecedentes vocales familiares | Texto libre | Texto |
| Antecedentes personales | 20 ítems: gripa a repetición, tos frecuente, bronquitis, rinitis alérgica, cáncer, parálisis facial, hipoacusia, cirugía de tiroides, disfonía, afonía, fonastenia, disfemia, disfagia, amigdalitis, laringitis, reflujo gastroesofágico, amigdalectomía, adenoidectomía, intubaciones recientes, otro + observaciones | Negativo / Positivo |
| Sintomatología actual | Dolor de garganta, sequedad, sensación de cuerpo extraño, ronquera, carraspera, voz temblorosa, cansancio al hablar, esfuerzo al hablar, secreciones constantes + descripción (2000 car.) | Casillas + texto |
| Hábitos extralaborales | Tabaco (ex-fumador, actual, no fumador), licor, cafeína, trasnocho, canto, consumo de líquido diario, ejercicio, otros + tiempo y frecuencia | Opción + texto |
| Órganos fonoarticulatorios | Labios, lengua, dientes, paladar duro, paladar blando, maxilar, músculos de la cara, músculos del cuello: normal / anormal / no se evalúa + observaciones | Opción |
| Respiración | Modo en reposo y en fonación (nasal, oral, mixto); tipo en reposo y en fonación (abdominal, costal superior, costal medio torácico, mixto); frecuencia respiratoria (resp/min); tiempo espiratorio soplo abierto y cerrado (s); tiempo de retención (s) | Opción + numérico |
| Cualidades de la voz | Tono (normal, agudo, grave), timbre (normal, ronco, chillón, nasalizado), intensidad (normal, aumentada, disminuida) + descripción | Opción |
| VHI-10 | 10 preguntas (funcional, físico, emocional) con escala Nunca – Siempre; valoración global e interpretación automáticas. Referencia citada: Manual Único de Calificación, Decreto 1507 de 2014 | Likert 0–4, calculado |
| Diagnóstico | Diagnóstico común (CIE-10) + interpretación: normal / anormal / no concluyente | Opciones |
| Remisiones | Foniatría, fonoaudiología, medicina general, medicina laboral, otorrinolaringología, psicología, terapia ocupacional, otras + motivo | Casillas + texto |
| Recomendaciones | Higiene vocal, pausas con ejercicios de respiración, hidratación (al menos 1 L/día), reposo vocal extralaboral, incluir en SVE de voz, evitar calefacción/aire acondicionado y cambios bruscos de temperatura, evitar bebidas muy frías o calientes, exámenes complementarios + observaciones | Casillas + texto |

Esta HC tiene un botón flotante "Sección" para saltar entre bloques; conviene replicarlo en ambos exámenes.

## Hallazgos y mejoras propuestas

| # | Hallazgo en SIMEON | Mejora propuesta | Fase |
| --- | --- | --- | --- |
| 1 | Identificación e información laboral se repiten completas en Tamiz y en Voz de la misma orden | Capturar en la orden; los exámenes heredan y solo se edita lo que cambió | Piloto |
| 2 | Umbrales digitados en tabla y audiograma aparte | Digitar en tabla (pasos de 5 dB, rango −10 a 120) con audiograma en vivo; teclado: Tab avanza por frecuencia | Piloto |
| 3 | PTA, SAL, ELI y Larsen como campos y botón opcional | Calcular siempre y mostrar; la profesional decide si van al reporte | Piloto |
| 4 | Clasificación GATISST y comparación CUAT/CUAP elegidas a mano | Sugerir la clasificación y la comparación contra la base (≥15 dB); la profesional confirma o corrige, y queda registrado si cambió la sugerencia | Piloto |
| 5 | Audiometría base gestionada con un botón manual | Historial longitudinal por trabajador; la primera audiometría queda como base y el sistema propone reemplazarla cuando hay CUAP | Piloto |
| 6 | Audiómetro y fecha de calibración escritos en cada examen | Catálogo de equipos con fecha de calibración; aviso si está vencida | Piloto |
| 7 | VHI-10 con puntaje 0 muestra interpretación "Leve"; numeración de ítems repetida (Físico 6 y Emocional 6) | Puntaje 0–40 calculado, puntos de corte configurables y validados por la profesional; numeración oficial 1–10 | Piloto |
| 8 | Recomendaciones y remisiones fijas en el formulario | Catálogos editables por examen + texto libre | Piloto |
| 9 | Navegación por secciones solo en Voz; guardado manual | Índice de secciones fijo en ambos exámenes, guardado automático de borrador e indicador de campos obligatorios pendientes | Piloto |
| 10 | Al cerrar, la HC queda bloqueada; cambios por bitácora | Igual: cerrada = inmutable; correcciones solo como nota aclaratoria con fecha, usuario y motivo | Piloto |
| 11 | Formatos imprime la HC; el concepto a la empresa está en otro menú | Dos salidas por examen: HC completa (trabajador/archivo) y certificado para la empresa con restricciones y recomendaciones, sin detalle clínico | Piloto |
| 12 | Foto por cámara; sin firma visible en el formulario | Foto por cámara web, firma del trabajador en pantalla táctil y firma registrada de la profesional (sin firma certificada, como se definió) | Piloto |
| 13 | Estadísticas y productividad con filtros por examen, convenio y fecha | Tablero de productividad y vigilancia (casos con CUAP, hipoacusias, VHI-10 alterado) | Fase 2 |
| 14 | Tamiz solo registra vía aérea | Modelo de datos ya preparado para vía ósea, logoaudiometría e inmitancia (audiometría completa) | Fase 2 |
